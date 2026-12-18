<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePackage;
use App\Services\Remitova\BillingCycle;
use App\Services\Remitova\DomainAvailabilityService;
use App\Services\Remitova\HostingProductTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RemitovaCatalogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.remitova.catalog', [
            'services'=>Service::query()->with('category')->orderBy('sort_order')->orderByDesc('id')->paginate(20,['*'],'services_page'),
            'packages'=>ServicePackage::query()->with('category')->orderBy('sort_order')->orderByDesc('id')->paginate(20,['*'],'packages_page'),
            'categories'=>ServiceCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'editService'=>$request->filled('edit_service')?Service::findOrFail($request->integer('edit_service')):new Service(['currency'=>'USD','is_published'=>true]),
            'editPackage'=>$request->filled('edit_package')?ServicePackage::findOrFail($request->integer('edit_package')):new ServicePackage(['currency'=>'USD','billing_cycle'=>'monthly','is_active'=>true]),
            'domainRequests'=>DB::table('remitova_domain_requests')->leftJoin('users','users.id','=','remitova_domain_requests.user_id')->leftJoin('remitova_invoices','remitova_invoices.id','=','remitova_domain_requests.invoice_id')->leftJoin('remitova_domains','remitova_domains.domain','=','remitova_domain_requests.domain')->select('remitova_domain_requests.*','users.name as customer_name','users.email as customer_email','remitova_invoices.number as invoice_number','remitova_invoices.total as invoice_total','remitova_invoices.amount_paid as invoice_paid','remitova_invoices.currency as invoice_currency','remitova_domains.registrar as portfolio_registrar','remitova_domains.expires_at as portfolio_expires_at')->latest('remitova_domain_requests.created_at')->paginate(20,['*'],'domains_page'),
            'domainPricing'=>DB::table('remitova_domain_pricing')->orderBy('tld')->get(),
            'domainRenewals'=>DB::getSchemaBuilder()->hasTable('remitova_domain_renewal_runs')
                ? DB::table('remitova_domain_renewal_runs as renewal_runs')
                    ->join('remitova_domains as renewal_domains','renewal_domains.id','=','renewal_runs.domain_id')
                    ->join('users as renewal_users','renewal_users.id','=','renewal_domains.user_id')
                    ->join('remitova_invoices as renewal_invoices','renewal_invoices.id','=','renewal_runs.invoice_id')
                    ->where(function ($query) {
                        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : null;
                        $tenantId ? $query->where('renewal_domains.tenant_id',$tenantId) : $query->whereNull('renewal_domains.tenant_id');
                    })->orderByDesc('renewal_runs.created_at')->limit(50)
                    ->get(['renewal_runs.*','renewal_domains.domain','renewal_domains.tenant_id','renewal_domains.auto_renew','renewal_users.name as customer_name','renewal_users.email as customer_email','renewal_invoices.number as invoice_number','renewal_invoices.status as invoice_status','renewal_invoices.total as invoice_total','renewal_invoices.currency as invoice_currency'])
                : collect(),
            'hostingServers'=>DB::table('remitova_servers')->where('status','active')->where(function ($query) {
                $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : null;
                $query->whereNull('tenant_id');
                if ($tenantId) $query->orWhere('tenant_id', $tenantId);
            })->orderBy('name')->get(['id','name','module','auto_provision']),
            'hostingPlans'=>DB::table('remitova_hosting_plans')->join('remitova_servers','remitova_servers.id','=','remitova_hosting_plans.server_id')
                ->where('remitova_hosting_plans.is_active',true)->where('remitova_servers.status','active')
                ->where(function ($query) {
                    $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : null;
                    $query->whereNull('remitova_servers.tenant_id');
                    if ($tenantId) $query->orWhere('remitova_servers.tenant_id',$tenantId);
                })->orderBy('remitova_servers.name')->orderBy('remitova_hosting_plans.name')
                ->get(['remitova_hosting_plans.server_id','remitova_hosting_plans.provider_plan_id','remitova_hosting_plans.name','remitova_hosting_plans.limits','remitova_servers.name as server_name']),
        ]);
    }

    public function storeService(Request $request): RedirectResponse
    {
        $data=$request->validate([
            'category_id'=>'required|integer|exists:service_categories,id','name'=>'required|string|max:191',
            'slug'=>'nullable|string|max:191|alpha_dash|unique:services,slug','service_type'=>'required|in:one_time,recurring,project,consulting',
            'summary'=>'nullable|string|max:1000','description'=>'nullable|string|max:20000','starting_price'=>'required|numeric|min:0|max:999999999',
            'currency'=>'required|in:USD','features_text'=>'nullable|string|max:5000','regions_text'=>'nullable|string|max:500','regional_prices_json'=>'nullable|string|max:10000',
            'seo_title'=>'nullable|string|max:191','seo_description'=>'nullable|string|max:320','image_path'=>'nullable|string|max:512',
            'image'=>'nullable|image|max:5120','sort_order'=>'nullable|integer|min:0|max:999999',
        ]);
        $record=new Service();
        $this->saveService($record,$data,$request);
        return redirect()->route('admin.remitova.catalog',['edit_service'=>$record->id])->with('success','Service listing saved.');
    }

    public function updateService(Request $request, int $id): RedirectResponse
    {
        $record=Service::findOrFail($id);
        $data=$request->validate([
            'category_id'=>'required|integer|exists:service_categories,id','name'=>'required|string|max:191',
            'slug'=>'required|string|max:191|alpha_dash|unique:services,slug,'.$record->id,'service_type'=>'required|in:one_time,recurring,project,consulting',
            'summary'=>'nullable|string|max:1000','description'=>'nullable|string|max:20000','starting_price'=>'required|numeric|min:0|max:999999999',
            'currency'=>'required|in:USD','features_text'=>'nullable|string|max:5000','regions_text'=>'nullable|string|max:500','regional_prices_json'=>'nullable|string|max:10000',
            'seo_title'=>'nullable|string|max:191','seo_description'=>'nullable|string|max:320','image_path'=>'nullable|string|max:512',
            'image'=>'nullable|image|max:5120','sort_order'=>'nullable|integer|min:0|max:999999',
        ]);
        $this->saveService($record,$data,$request);
        return redirect()->route('admin.remitova.catalog',['edit_service'=>$record->id])->with('success','Service listing updated.');
    }

    private function saveService(Service $record,array $data,Request $request): void
    {
        $features=$this->csv($data['features_text']??'');$regions=$this->csv($data['regions_text']??'');
        $imagePath=trim((string)($data['image_path']??$record->image_path));
        if($request->hasFile('image')) $imagePath='/storage/'.$request->file('image')->store('remitova/services','public');
        $record->fill([
            'category_id'=>$data['category_id'],'name'=>$data['name'],'slug'=>($data['slug']??'')?:Str::slug($data['name']),
            'service_type'=>$data['service_type'],'summary'=>$data['summary']??null,'description'=>$data['description']??null,
            'starting_price'=>$data['starting_price'],'currency'=>strtoupper($data['currency']),'features'=>$features,
            'region_codes'=>$regions,'seo_title'=>$data['seo_title']??null,'seo_description'=>$data['seo_description']??null,
            'regional_prices'=>$this->parseRegionalPrices($data['regional_prices_json']??null),'image_path'=>$imagePath!==''?$imagePath:'/images/remitova/service-default.svg','is_featured'=>$request->boolean('is_featured'),
            'sort_order'=>(int)($data['sort_order']??0),'is_published'=>$request->boolean('is_published'),
        ])->save();
    }

    public function destroyService(int $id): RedirectResponse
    {
        $service=Service::findOrFail($id);
        if(DB::table('remitova_orders')->where('service_id',$id)->exists()){
            $service->update(['is_published'=>false]);
            return back()->with('info','This service has order history, so it was unpublished instead of deleted.');
        }
        $service->delete();
        return back()->with('success','Service listing deleted.');
    }

    public function storePackage(Request $request): RedirectResponse
    {
        $data=$this->validatePackage($request);
        $package=new ServicePackage();$this->savePackage($package,$data,$request);
        return redirect()->route('admin.remitova.catalog',['edit_package'=>$package->id])->with('success','Service package saved.');
    }

    public function updatePackage(Request $request,int $id): RedirectResponse
    {
        $package=ServicePackage::findOrFail($id);$data=$this->validatePackage($request,$package->id);$this->savePackage($package,$data,$request);
        return redirect()->route('admin.remitova.catalog',['edit_package'=>$package->id])->with('success','Service package updated.');
    }

    private function validatePackage(Request $request,?int $ignoreId=null): array
    {
        $data = $request->validate([
            'category_id'=>'nullable|integer|exists:service_categories,id','name'=>'required|string|max:191',
            'slug'=>'nullable|string|max:191|alpha_dash|unique:service_packages,slug,'.($ignoreId??'NULL'),
            'package_type'=>'required|string|max:48','hosting_server_id'=>'nullable|integer|exists:remitova_servers,id',
            'provisioning_plan'=>'nullable|string|max:120|regex:/^[A-Za-z0-9_. -]*$/',
            'description'=>'nullable|string|max:5000','price'=>'required|numeric|min:0|max:999999999',
            'currency'=>'required|in:USD','billing_cycle'=>['required',\Illuminate\Validation\Rule::in(BillingCycle::CATALOG)],
            'features_text'=>'nullable|string|max:5000','limits_json'=>'nullable|string|max:8000','regional_prices_json'=>'nullable|string|max:10000','image_path'=>'nullable|string|max:512','image'=>'nullable|image|max:5120',
            'sort_order'=>'nullable|integer|min:0|max:999999',
        ]);
        $data['limits'] = $this->parsePackageLimits($data['limits_json'] ?? null);
        if (! empty($data['provisioning_plan']) && ! HostingProductTypes::supports($data['package_type'])) {
            throw ValidationException::withMessages(['provisioning_plan' => 'Provider plans can only be assigned to hosting, reseller, VPS or dedicated server products.']);
        }
        if (! empty($data['provisioning_plan']) && empty($data['hosting_server_id'])) {
            throw ValidationException::withMessages(['hosting_server_id' => 'Select the server that owns this provider plan.']);
        }
        if (! empty($data['hosting_server_id'])) {
            if (! HostingProductTypes::supports($data['package_type'])) {
                throw ValidationException::withMessages(['hosting_server_id' => 'Only hosting, reseller, VPS or dedicated server products can be assigned to a hosting server.']);
            }
            $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : null;
            $server = DB::table('remitova_servers')->where('id', $data['hosting_server_id'])->where('status', 'active')
                ->where(function ($query) use ($tenantId) {
                    $query->whereNull('tenant_id');
                    if ($tenantId) $query->orWhere('tenant_id', $tenantId);
                })->first();
            if (! $server || ! in_array($server->module, ['manual', 'cpanel', 'custom_api', 'hostinger', 'cyberpanel'], true)
                || (in_array($server->module, ['cpanel', 'hostinger', 'cyberpanel'], true) && $data['package_type'] !== 'hosting')) {
                throw ValidationException::withMessages(['hosting_server_id' => 'Choose an active compatible server. WHM/cPanel accounts are available for shared hosting products; reseller, VPS and dedicated plans require a compatible custom API or manual setup.']);
            }
            if (! empty($data['provisioning_plan'])) {
                $mappedPlanExists = DB::table('remitova_hosting_plans')->where('provider_plan_id', $data['provisioning_plan'])
                    ->where('is_active', true)->exists();
                $mappedPlanBelongsToServer = DB::table('remitova_hosting_plans')->where('provider_plan_id', $data['provisioning_plan'])
                    ->where('server_id', $server->id)->where('is_active', true)->exists();
                if ($mappedPlanExists && ! $mappedPlanBelongsToServer) {
                    throw ValidationException::withMessages(['provisioning_plan' => 'Choose a provider plan imported from the selected server.']);
                }
            }
        }

        return $data;
    }

    private function parsePackageLimits(?string $json): array
    {
        $json = trim((string) $json);
        if ($json === '') return [];
        $limits = json_decode($json, true);
        if (! is_array($limits) || (array_is_list($limits) && $limits !== [])) {
            throw ValidationException::withMessages(['limits_json' => 'Limits must be a JSON object of named values.']);
        }
        if (count($limits) > 100) {
            throw ValidationException::withMessages(['limits_json' => 'A package can define at most 100 limits.']);
        }
        foreach ($limits as $key => $value) {
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_. -]{0,63}$/', (string) $key)
                || (! is_scalar($value) && $value !== null)
                || (is_string($value) && strlen($value) > 500)) {
                throw ValidationException::withMessages(['limits_json' => 'Each limit needs a short name and a scalar value.']);
            }
        }

        return $limits;
    }

    private function savePackage(ServicePackage $package,array $data,Request $request): void
    {
        $features=$this->csv($data['features_text']??'');$imagePath=trim((string)($data['image_path']??$package->image_path));
        if($request->hasFile('image')) $imagePath='/storage/'.$request->file('image')->store('remitova/packages','public');
        $package->fill([
            'category_id'=>$data['category_id']??null,'name'=>$data['name'],'slug'=>($data['slug']??'')?:Str::slug($data['name']),
            'package_type'=>$data['package_type'],'hosting_server_id'=>$data['hosting_server_id']??null,
            'provisioning_plan'=>trim((string)($data['provisioning_plan']??''))?:null,
            'description'=>$data['description']??null,'price'=>$data['price'],
            'currency'=>strtoupper($data['currency']),'billing_cycle'=>$data['billing_cycle'],'features'=>$features,
            'limits'=>$data['limits']??[],
            'regional_prices'=>$this->parseRegionalPrices($data['regional_prices_json']??null),'image_path'=>$imagePath!==''?$imagePath:'/images/remitova/service-default.svg','is_featured'=>$request->boolean('is_featured'),
            'sort_order'=>(int)($data['sort_order']??0),'is_active'=>$request->boolean('is_active'),
        ])->save();
    }

    public function destroyPackage(int $id): RedirectResponse
    {
        $package=ServicePackage::findOrFail($id);
        if(DB::table('remitova_orders')->where('package_id',$id)->exists()){
            $package->update(['is_active'=>false]);
            return back()->with('info','This package has order history, so it was archived instead of deleted.');
        }
        $package->delete();
        return back()->with('success','Package deleted.');
    }

    public function retryDomainRenewal(int $id): RedirectResponse
    {
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : null;
        $run = DB::transaction(function () use ($id, $tenantId) {
            $query = DB::table('remitova_domain_renewal_runs')->where('id', $id)->where('status', 'failed')->lockForUpdate();
            $run = $query->first();
            abort_unless($run, 404);
            $domainQuery = DB::table('remitova_domains')->where('id', $run->domain_id);
            $tenantId ? $domainQuery->where('tenant_id', $tenantId) : $domainQuery->whereNull('tenant_id');
            $domain = $domainQuery->lockForUpdate()->first();
            abort_unless($domain && $domain->status === 'active' && $domain->auto_renew
                && (string) $domain->expires_at === (string) $run->for_expiry, 409,
                'The domain renewal is no longer eligible; reconcile the domain and invoice before retrying.');
            $invoice = DB::table('remitova_invoices')->where('id', $run->invoice_id)->lockForUpdate()->first();
            abort_unless($invoice && $invoice->status === 'paid' && (float) $invoice->amount_paid + 0.01 >= (float) $invoice->total,
                422, 'The renewal invoice must be fully paid before retrying the registrar call.');
            DB::table('remitova_domain_renewal_runs')->where('id', $run->id)->where('status', 'failed')->update([
                'status' => 'queued', 'failure_message' => null, 'updated_at' => now(),
            ]);
            return $run;
        });
        \App\Jobs\RenewPaidDomain::dispatch((int) $run->id)->afterCommit();
        DB::table('remitova_audit_logs')->insert([
            'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'domain.renewal_retried',
            'subject_type' => 'domain_renewal', 'subject_id' => $run->id, 'ip_address' => request()->ip(),
            'metadata' => json_encode(['invoice_id' => $run->invoice_id]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Paid domain renewal queued for an idempotent registrar retry.');
    }

    public function registerDomainRequest(int $id): RedirectResponse
    {
        $requestRow = DB::table('remitova_domain_requests')->where('id', $id)->first();
        abort_unless($requestRow && $requestRow->order_id && $requestRow->invoice_id, 404);
        abort_unless(in_array($requestRow->status, ['paid', 'failed', 'registering'], true), 422, 'Only a paid or previously failed domain order can be submitted to the registrar.');
        $paid = DB::table('remitova_invoices')->where('id', $requestRow->invoice_id)
            ->where('order_id', $requestRow->order_id)->where('status', 'paid')->exists();
        abort_unless($paid, 422, 'The linked domain invoice must be fully paid before registrar submission.');
        $pricing = DB::table('remitova_domain_pricing')->where('is_active', true)->where('registrar_provider', 'custom_api')->get()
            ->filter(fn ($row) => str_ends_with(strtolower((string) $requestRow->domain), '.'.strtolower((string) $row->tld)))
            ->sortByDesc(fn ($row) => strlen((string) $row->tld))->first();
        abort_unless($pricing, 422, 'Assign this TLD to the custom API registrar before automatic registration.');

        DB::table('remitova_domain_requests')->where('id', $id)->update(['status' => 'paid', 'updated_at' => now()]);
        \App\Jobs\ProvisionPaidDomainOrder::dispatch((int) $requestRow->order_id);

        return back()->with('success', 'Paid domain registration submitted to the configured registrar queue.');
    }

    public function updateDomainRequest(Request $request,int $id): RedirectResponse
    {
        $data=$request->validate([
            'status'=>'required|in:pending,paid,quoted,approved,registering,rejected,failed,cancelled,registered',
            'admin_note'=>'nullable|string|max:2000','registrar'=>'required_if:status,registered|nullable|string|max:60',
            'expires_at'=>'required_if:status,registered|nullable|date|after:today',
        ]);
        $requestRow=DB::table('remitova_domain_requests')->where('id',$id)->first();
        abort_unless($requestRow,404);
        if ($data['status'] === 'registered') {
            abort_unless($requestRow->order_id, 422, 'A paid customer order is required before recording domain registration.');
            $hasPaidInvoice = $requestRow->invoice_id && DB::table('remitova_invoices')
                ->where('id', $requestRow->invoice_id)->where('order_id', $requestRow->order_id)->where('status', 'paid')->exists();
            abort_unless($hasPaidInvoice, 422, 'The linked domain order invoice must be fully paid before recording registration.');
        }
        DB::transaction(function()use($requestRow,$data){
            DB::table('remitova_domain_requests')->where('id',$requestRow->id)->update(['status'=>$data['status'],'admin_note'=>$data['admin_note']??null,'updated_at'=>now()]);
            if($data['status']==='registered'){
                $domain=DB::table('remitova_domains')->where('domain',$requestRow->domain)->first();
                abort_if($domain && (int)$domain->user_id!==(int)$requestRow->user_id,409,'That domain is already attached to another customer.');
                $serviceInstance = $requestRow->order_id ? DB::table('remitova_service_instances')->where('order_id', $requestRow->order_id)->where('domain', $requestRow->domain)->first() : null;
                $payload=['tenant_id'=>$requestRow->tenant_id,'order_id'=>$requestRow->order_id,'service_instance_id'=>$serviceInstance?->id,'user_id'=>$requestRow->user_id,'domain'=>$requestRow->domain,'registrar'=>$data['registrar'],'status'=>'active','registered_at'=>now()->toDateString(),'expires_at'=>$data['expires_at'],'auto_renew'=>false,'locked'=>true,'updated_at'=>now()];
                if($domain) DB::table('remitova_domains')->where('id',$domain->id)->update($payload);
                else DB::table('remitova_domains')->insert($payload+['created_at'=>now()]);
                if ($requestRow->order_id) {
                    DB::table('remitova_service_instances')->where('order_id', $requestRow->order_id)->where('domain', $requestRow->domain)->update([
                        'status' => 'active', 'next_due_at' => $data['expires_at'], 'last_provisioned_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('remitova_orders')->where('id', $requestRow->order_id)->update(['status' => 'active', 'updated_at' => now()]);
                }
            }
        });
        return back()->with('success',$data['status']==='registered'?'Registrar-confirmed domain added to the customer portfolio.':'Domain request status updated.');
    }

    public function storeDomainPricing(Request $request, ?int $id = null): RedirectResponse
    {
        $data=$request->validate([
            'tld'=>'required|string|max:20','currency'=>'required|string|size:3|alpha',
            'registration_price'=>'required|numeric|min:0|max:999999999','renewal_price'=>'required|numeric|min:0|max:999999999',
            'transfer_price'=>'required|numeric|min:0|max:999999999','min_years'=>'required|integer|min:1|max:10',
            'registrar_provider'=>'required|in:manual,custom_api',
        ]);
        $tld=strtolower(ltrim(trim($data['tld']),'.'));
        if(!in_array($tld,DomainAvailabilityService::SUPPORTED_TLDS,true)) return back()->withInput()->withErrors(['tld'=>'This extension is not currently supported by the domain search.']);
        $payload=['tld'=>$tld,'currency'=>strtoupper($data['currency']),'registration_price'=>$data['registration_price'],
            'renewal_price'=>$data['renewal_price'],'transfer_price'=>$data['transfer_price'],'min_years'=>$data['min_years'],
            'registrar_provider'=>$data['registrar_provider'],
            'is_active'=>$request->boolean('is_active'),'updated_at'=>now()];
        $existing=DB::table('remitova_domain_pricing')->where('tld',$tld)->first();
        if($existing) DB::table('remitova_domain_pricing')->where('id',$existing->id)->update($payload);
        else DB::table('remitova_domain_pricing')->insert($payload+['created_at'=>now()]);
        return back()->with('success','Domain price saved. Displayed prices are estimates until a registrar confirms them.');
    }

    public function deleteDomainPricing(int $id): RedirectResponse
    {
        DB::table('remitova_domain_pricing')->where('id',$id)->delete();
        return back()->with('success','Domain pricing row deleted. Existing orders and invoices are unchanged.');
    }

    private function parseRegionalPrices(?string $json): array
    {
        if(trim((string)$json)==='') return [];
        $prices=json_decode($json,true);
        if(!is_array($prices)||json_last_error()!==JSON_ERROR_NONE) throw ValidationException::withMessages(['regional_prices_json'=>'Regional prices must be valid JSON.']);
        $normalized=[];
        foreach($prices as $region=>$price){
            $region=strtoupper(trim((string)$region));
            if(!preg_match('/^(?:[A-Z]{2}|GLOBAL)$/',$region)||!is_array($price)||!isset($price['price'],$price['currency'])||!is_numeric($price['price'])||(float)$price['price']<0||!preg_match('/^[A-Z]{3}$/i',(string)$price['currency'])){
                throw ValidationException::withMessages(['regional_prices_json'=>'Use entries like {"KE":{"price":12000,"currency":"KES"}} with ISO country codes.']);
            }
            $normalized[$region]=['price'=>round((float)$price['price'],2),'currency'=>strtoupper($price['currency'])];
        }
        return $normalized;
    }

    private function csv(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim',explode(',',str_replace(["\r","\n"],',',$value))),static fn($item)=>$item!=='')));
    }
}
