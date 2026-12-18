<?php
namespace App\Console\Commands;

use App\Models\IspRouter;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Console\Command;

final class SyncRoutersCommand extends Command
{
    protected $signature='router:sync {--router=* : Only synchronise these router ids} {--reseller= : Only synchronise routers of this reseller}';
    protected $description='Create/remove MikroTik hotspot users (and PPPoE secrets) so every router matches the paid sessions on the platform';

    public function handle(RouterProvisioner $provisioner): int
    {
        $query=IspRouter::query()->orderBy('reseller_id')->orderBy('id');
        $ids=array_values(array_filter(array_map('intval',(array)$this->option('router'))));
        if($ids) $query->whereIn('id',$ids);
        if($this->option('reseller')) $query->where('reseller_id',(int)$this->option('reseller'));
        $totals=['routers'=>0,'provisioned'=>0,'removed'=>0,'kept'=>0,'errors'=>0];
        foreach($query->cursor() as $router) {
            $summary=$provisioner->syncRouter($router);
            $totals['routers']++;
            foreach(['provisioned','removed','kept'] as $key) { $totals[$key]+=$summary[$key]; }
            $totals['errors']+=count($summary['errors']);
            $this->line(sprintf('router %d (%s): %d provisioned, %d kept, %d removed%s%s',$router->id,$router->host,$summary['provisioned'],$summary['kept'],$summary['removed'],isset($summary['portal_redirect'])?' — portal redirect '.($summary['portal_redirect'] ?? '').(isset($summary['portal_url'])?' ('.($summary['portal_url'] ?? '').')':''):'',$summary['errors']?' — errors: '.implode(' | ',array_slice($summary['errors'],0,3)):''));
        }
        $this->line('totals: '.json_encode($totals));
        return $totals['errors']>0?self::FAILURE:self::SUCCESS;
    }
}
