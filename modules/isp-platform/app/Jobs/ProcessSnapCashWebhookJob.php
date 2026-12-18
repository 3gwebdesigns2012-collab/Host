<?php
namespace App\Jobs;

use App\Services\Payments\ProcessSnapCashEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ProcessSnapCashWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries=5;
    public int $backoff=10;

    public function __construct(public string $eventKey, public string $scope) {}

    public function handle(ProcessSnapCashEvent $processor): void
    {
        $event=DB::table('webhook_inbox')->where('provider','snapcashpay')->where('event_key',$this->eventKey)->where('scope',$this->scope)->first();
        if(!$event || $event->processing_status==='processed') return;
        DB::table('webhook_inbox')->where('id',$event->id)->update(['processing_status'=>'processing','updated_at'=>now()]);
        $processor->handle($event->raw_body,$this->eventKey,$this->scope);
        DB::table('webhook_inbox')->where('id',$event->id)->update(['processing_status'=>'processed','processed_at'=>now(),'updated_at'=>now()]);
    }

    public function failed(Throwable $exception): void
    {
        DB::table('webhook_inbox')->where('provider','snapcashpay')->where('event_key',$this->eventKey)->where('scope',$this->scope)->update(['processing_status'=>'failed','updated_at'=>now()]);
        report($exception);
    }
}
