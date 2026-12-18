<?php
namespace App\Services\Notifications;

use App\Services\Billing\TenantLimitService;
use App\Services\Sms\ResellerSmsSender;
use Illuminate\Http\Client\HttpException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Bulk / scheduled campaigns to a tenant audience, delivered over SMS and/or WhatsApp; runs idempotently from the scheduler. */
final class CampaignService
{
    public const AUDIENCES = ['all' => 'All clients with a phone number', 'active' => 'Clients with a live paid session', 'expiring' => 'Live sessions ending within 24 hours', 'expired' => 'Sessions that ended in the last 7 days (no live session)', 'inactive' => 'Clients who have never bought a bundle'];
    public const CHANNELS = ['sms', 'whatsapp', 'both'];

    public function __construct(private readonly ResellerSmsSender $sms, private readonly WhatsAppService $whatsapp, private readonly TenantLimitService $limits) {}

    /** Distinct recipient phones for an audience. @return array<string, array{name:?string, client_id:int}> */
    public function recipients(int $resellerId, string $audience): array
    {
        $now = now();
        $rows = match ($audience) {
            'all' => DB::table('isp_clients')->where('reseller_id', $resellerId)->where('phone', '!=', '')->get(['id', 'name', 'phone']),
            'active' => DB::table('client_sessions as s')->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.reseller_id', $resellerId)->where('s.status', 'active')->where('s.paid_until', '>', $now)->get(['c.id', 'c.name', 'c.phone']),
            'expiring' => DB::table('client_sessions as s')->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.reseller_id', $resellerId)->where('s.status', 'active')->whereBetween('s.paid_until', [$now, $now->copy()->addHours(24)])->get(['c.id', 'c.name', 'c.phone']),
            'expired' => DB::table('client_sessions as s')->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.reseller_id', $resellerId)->whereIn('s.status', ['expired', 'revoked'])->whereBetween('s.paid_until', [$now->copy()->subDays(7), $now])
                ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('client_sessions as live')->whereColumn('live.isp_client_id', 'c.id')->where('live.status', 'active')->where('live.paid_until', '>', $now))
                ->get(['c.id', 'c.name', 'c.phone']),
            'inactive' => DB::table('isp_clients as c')->where('c.reseller_id', $resellerId)->where('c.phone', '!=', '')->whereNotExists(static fn($q) => $q->selectRaw('1')->from('client_sessions as s')->whereColumn('s.isp_client_id', 'c.id'))->get(['c.id', 'c.name', 'c.phone']),
            default => collect(),
        };
        $out = [];
        foreach ($rows as $row) {
            $phone = $this->whatsapp->msisdn((string)$row->phone);
            if ($phone !== null && ! isset($out[$phone])) { $out[$phone] = ['name' => $row->name, 'client_id' => (int)$row->id]; }
        }
        return $out;
    }

    public function create(int $resellerId, array $data, int $userId): object
    {
        $now = now();
        $id = DB::table('sms_campaigns')->insertGetId(['reseller_id' => $resellerId, 'name' => $data['name'], 'message' => $data['message'], 'audience' => $data['audience'], 'channels' => $data['channels'] ?? 'sms', 'scheduled_at' => $data['scheduled_at'] ?? null, 'status' => 'scheduled', 'created_by' => $userId, 'created_at' => $now, 'updated_at' => $now]);
        if (empty($data['scheduled_at'])) { $this->run($this->find($resellerId, $id)); }
        return $this->find($resellerId, $id);
    }

    public function cancel(int $resellerId, int $id): object
    {
        $campaign = $this->find($resellerId, $id);
        if ($campaign->status === 'scheduled') { DB::table('sms_campaigns')->where('id', $id)->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]); }
        return $this->find($resellerId, $id);
    }

    /** Runs every due campaign (scheduled time reached or immediate). @return int campaigns processed */
    public function runDue(int $limit = 20): int
    {
        $due = DB::table('sms_campaigns')->where('status', 'scheduled')->where(static function ($q): void { $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()); })->orderBy('id')->limit($limit)->get();
        $processed = 0;
        foreach ($due as $campaign) {
            $locked = DB::table('sms_campaigns')->where('id', $campaign->id)->where('status', 'scheduled')->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
            if (! $locked) { continue; }
            $this->run($this->find((int)$campaign->reseller_id, (int)$campaign->id));
            $processed++;
        }
        return $processed;
    }

    public function run(object $campaign): void
    {
        $startedAt = now();
        $errors = [];
        $recipients = $this->recipients((int)$campaign->reseller_id, (string)$campaign->audience);
        $phones = array_keys($recipients);
        $channels = (string)$campaign->channels;
        try {
            if ($channels !== 'whatsapp') { $this->limits->assertCan((int)$campaign->reseller_id, 'sms_monthly', count($phones)); }
        } catch (HttpException $e) {
            DB::table('sms_campaigns')->where('id', $campaign->id)->update(['status' => 'failed', 'recipients_count' => count($phones), 'summary' => $e->getMessage(), 'started_at' => $startedAt, 'finished_at' => now(), 'updated_at' => now()]);
            return;
        }
        foreach (array_chunk($phones, 50) as $chunk) {
            if ($channels === 'sms' || $channels === 'both') {
                try { $this->sms->send((int)$campaign->reseller_id, $chunk, (string)$campaign->message, 'campaign:'.$campaign->id); }
                catch (Throwable $e) { $errors[] = 'sms: '.$e->getMessage(); }
            }
            if ($channels === 'whatsapp' || $channels === 'both') {
                $result = $this->whatsapp->send((int)$campaign->reseller_id, $chunk, (string)$campaign->message, [], 'campaign:'.$campaign->id);
                if (isset($result['error'])) { $errors[] = 'whatsapp: '.$result['error']; }
                elseif ($result['failed'] > 0) { $errors[] = 'whatsapp: '.$result['failed'].' recipient(s) rejected'; }
            }
        }
        $sent = DB::table('sms_logs')->where('reseller_id', $campaign->reseller_id)->where('campaign', 'campaign:'.$campaign->id)->whereIn('status', ['sent', 'queued'])->where('created_at', '>=', $startedAt)->count();
        $failed = DB::table('sms_logs')->where('reseller_id', $campaign->reseller_id)->where('campaign', 'campaign:'.$campaign->id)->where('status', 'failed')->where('created_at', '>=', $startedAt)->count();
        $status = $sent === 0 ? 'failed' : ($failed > 0 || $errors !== [] ? 'partial' : 'done');
        DB::table('sms_campaigns')->where('id', $campaign->id)->update([
            'status' => $status, 'recipients_count' => count($phones), 'sent_count' => $sent, 'failed_count' => $failed,
            'summary' => implode('; ', array_slice(array_merge($errors, [$sent.' delivered, '.$failed.' failed to '.count($phones).' recipients']), 0, 3)), 'started_at' => $startedAt, 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function find(int $resellerId, int $id): object
    {
        return DB::table('sms_campaigns')->where('reseller_id', $resellerId)->where('id', $id)->first() ?? abort(404, 'Campaign not found.');
    }
}
