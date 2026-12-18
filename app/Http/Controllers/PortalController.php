<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use App\Models\Currency;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePackage;
use App\Services\Remitova\BillingCycle;
use App\Services\Remitova\DomainAvailabilityService;
use App\Services\Remitova\HostingProductTypes;
use App\Services\Remitova\SeoIndexerManager;
use App\Services\Payments\PaymentGatewayManager;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PortalController extends BaseController
{
    private array $sections = [
        'services'=>['Digital services','Expert delivery across development, infrastructure, growth and business systems.','Layers'],
        'packages'=>['Packages','Compare published Remitova service packages and request the right fit.','PackageOpen'],
        'hosting'=>['Hosting & infrastructure','Provision, monitor and manage your digital infrastructure.','Server'],
        'isp'=>['ISP reseller workspace','Choose your ISP billing package, launch your network workspace and configure how you collect from your own customers.','Wifi'],
        'domains'=>['Domains','Bring domain registration, renewals and DNS operations into one workspace.','Globe2'],
        'billing'=>['Billing center','Clear oversight for invoices, quotes, payments and account credit.','Wallet'],
        'invoices'=>['Invoices','Review invoice status, payment history and upcoming due dates.','ReceiptText'],
        'quotes'=>['Quotes','Turn project scope into a transparent, milestone-backed proposal.','FileCheck2'],
        'orders'=>['Orders','Follow service delivery from order to completion.','ShoppingBag'],
        'downloads'=>['Downloads & Licenses','Your purchased digital products, license keys and signed downloads.','Download'],
        'support'=>['Support desk','Reach the right team and keep every update in context.','LifeBuoy'],
        'knowledgebase'=>['Knowledge base','Practical answers and guides for your team.','BookOpen'],
        'announcements'=>['Announcements','Service updates, product news and planned maintenance.','Megaphone'],
        'status'=>['System status','A clear view of platform availability and incidents.','Activity'],
        'seo'=>['SEO intelligence','Research, audit and measure organic visibility.','ChartNoAxesCombined'],
        'smm'=>['Social growth','Discover campaign options and follow delivery in one place.','Share2'],
        'monitoring'=>['Uptime monitoring','Watch availability, speed, DNS and SSL health.','MonitorCheck'],
        'ai'=>['AI workspace','Configure helpful AI capabilities with usage controls.','Sparkles'],
        'integrations'=>['Integrations','Connect providers and extend your Remitova workspace.','Blocks'],
        'github'=>['GitHub workspace','Bring repositories, issues and deployment activity together.','Github'],
        'developers'=>['Developer API','Use scoped Remitova API credentials to access enabled client and operations endpoints.','Code2'],
        'tenants'=>['Tenant management','Configure regional identities, domains and settings.','PanelsTopLeft'],
        'admin'=>['Operations dashboard','Operations health · Core platform areas for customers, billing, services and delivery.','LayoutDashboard'],
        'clients'=>['Client accounts','Review account activity, contacts and service history.','UsersRound'],
        'reports'=>['Reports & analytics','Understand activity with clear operational reporting.','ChartColumnIncreasing'],
        'automation'=>['Automation','Monitor scheduled work and recurring operations.','Workflow'],
        'modules'=>['Modules & providers','Manage payment, communication and provisioning integrations.','Puzzle'],
        'security'=>['Security center','Review access controls, audit activity and protection settings.','ShieldCheck'],
        'projects'=>['Project studio','Scope a new digital project and get a human-reviewed proposal.','FolderKanban'],
        'about'=>['About Remitova','Meet your connected digital services and operations partner.','Building2'],
        'contact'=>['Contact Remitova','Reach the right team for your next step.','MessageCircle'],
        'profile'=>['Account profile','Manage your details and account preferences.','CircleUserRound'],
    ];

    public function domains()
    {
        return $this->show('domains');
    }

    public function clientDashboard()
    {
        $user=auth()->user();
        $userId=(int)$user->id;
        $tenant=$this->sharedData()['tenant'];
        $openInvoiceQuery=DB::table('remitova_invoices')->where('user_id',$userId)->whereIn('status',['due','unpaid','partial','overdue']);
        $openInvoices=(clone $openInvoiceQuery);
        $amountDueByCurrency=(clone $openInvoiceQuery)->select('currency')->selectRaw('COALESCE(SUM(total-amount_paid),0) as amount')->groupBy('currency')->get();
        $singleCurrencyBalance=$amountDueByCurrency->count()===1?$amountDueByCurrency->first():null;
        $metrics=[
            'active_services'=>(int)DB::table('remitova_service_instances')->where('user_id',$userId)->where('status','active')->count(),
            'open_invoices'=>(int)$openInvoices->count(),
            'amount_due'=>$singleCurrencyBalance?(float)$singleCurrencyBalance->amount:0.0,
            'amount_due_currency'=>$singleCurrencyBalance?strtoupper((string)$singleCurrencyBalance->currency):null,
            'multiple_balance_currencies'=>$amountDueByCurrency->count()>1,
            'open_tickets'=>(int)DB::table('remitova_tickets')->where('user_id',$userId)->whereIn('status',['open','in_progress','customer_reply'])->count(),
        ];
        $instances=DB::table('remitova_service_instances')->where('user_id',$userId)->latest()->limit(6)->get();
        $invoices=DB::table('remitova_invoices')->where('user_id',$userId)->latest()->limit(6)->get();
        $tickets=DB::table('remitova_tickets')->where('user_id',$userId)->where('tenant_id',$this->currentTenantId())->latest()->limit(5)->get();
        $briefQuery=DB::table('remitova_project_briefs')->where('user_id',$userId);
        $tenantId=$this->currentTenantId();
        $tenantId ? $briefQuery->where('tenant_id',$tenantId) : $briefQuery->whereNull('tenant_id');
        $briefs=$briefQuery->latest()->limit(4)->get();
        return view('remitova.dashboard',compact('user','tenant','metrics','instances','invoices','tickets','briefs'));
    }

    public function home()
    {
        $data=$this->sharedData();
        $tenant=$data['tenant'];
        $homeKey=$tenant && $tenant->slug!=='kenya'?'home-'.$tenant->slug:'home';
        $cmsPage=CmsPage::forKey($homeKey) ?? CmsPage::forKey('home');
        $featured=Service::query()->where('is_published',true)->where('is_featured',true)->orderBy('sort_order')->orderBy('name')->limit(8)->get();
        if($featured->isEmpty()) $featured=Service::query()->where('is_published',true)->orderBy('sort_order')->orderBy('name')->limit(8)->get();
        $this->applyRegionalPrices($featured);
        $featuredPackages=ServicePackage::query()->where('is_active',true)->orderByDesc('is_featured')->orderBy('sort_order')->limit(4)->get();
        $this->applyRegionalPrices($featuredPackages);
        return view('remitova.home',$data+[
            'active'=>'home','cmsPage'=>$cmsPage,'homeSections'=>$cmsPage?->sections ?? [],
            'featuredServices'=>$featured,
            'featuredPackages'=>$featuredPackages,
            'homeCategories'=>ServiceCategory::query()->where('is_active',true)->orderBy('sort_order')->limit(8)->get(),
            'domainSearchResult'=>session('domain_search_result'),
        ]);
    }

    public function serviceDetail(string $category, string $service)
    {
        $categoryRecord=ServiceCategory::query()->where('slug',$category)->where('is_active',true)->firstOrFail();
        $serviceRecord=Service::query()->with('category')->where('category_id',$categoryRecord->id)
            ->where('slug',$service)->where('is_published',true)->firstOrFail();
        $relatedPackages=ServicePackage::query()->where('category_id',$categoryRecord->id)->where('is_active',true)
            ->orderBy('sort_order')->limit(6)->get();
        $this->applyRegionalPrices($serviceRecord);
        $this->applyRegionalPrices($relatedPackages);
        $tenant=$this->sharedData()['tenant'];
        return view('remitova.service-detail',[
            'tenant'=>$tenant,'service'=>$serviceRecord,'category'=>$categoryRecord,
            'relatedPackages'=>$relatedPackages,'currency'=>$serviceRecord->currency,
            'canonical'=>route('remitova.service-detail',['category'=>$categoryRecord->slug,'service'=>$serviceRecord->slug]),
        ]);
    }

    public function searchDomain(Request $request, DomainAvailabilityService $availability)
    {
        $data=$request->validate([
            'label'=>['required','string','max:63','regex:/^[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?$/'],
            'tld'=>['required','string',\Illuminate\Validation\Rule::in(DomainAvailabilityService::SUPPORTED_TLDS)],
        ]);
        $result=$availability->check($data['label'],$data['tld']);
        DB::table('remitova_domain_searches')->insert([
            'tenant_id'=>$this->currentTenantId(),'user_id'=>auth()->id(),'domain'=>$result['domain'],
            'status'=>$result['status'],'provider'=>$result['provider'],'checked_at'=>$result['checked_at'],
            'result'=>json_encode(['message'=>$result['message']]),'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('domain_search_result',$result);
    }

    public function requestDomain(Request $request, DomainAvailabilityService $availability)
    {
        $data = $request->validate([
            'domain' => 'required|string|max:253|regex:/^[a-z0-9-]+\.[a-z.]+$/i',
            'customer_note' => 'nullable|string|max:1000',
            'auto_renew' => 'nullable|boolean',
            'registrant_name' => 'required|string|min:2|max:160',
            'registrant_organization' => 'nullable|string|max:160',
            'registrant_email' => 'required|email|max:191',
            'registrant_phone' => ['required', 'string', 'min:7', 'max:25', 'regex:/^[+0-9(). -]+$/'],
            'registrant_address' => 'required|string|min:3|max:191',
            'registrant_city' => 'required|string|min:2|max:120',
            'registrant_region' => 'nullable|string|max:120',
            'registrant_postal_code' => 'required|string|min:1|max:30',
            'registrant_country' => 'required|string|size:2|alpha',
        ]);
        $domain = strtolower(trim($data['domain']));
        $tld = null;
        $label = null;
        foreach (DomainAvailabilityService::SUPPORTED_TLDS as $candidate) {
            $suffix = '.'.$candidate;
            if (str_ends_with($domain, $suffix)) {
                $tld = $candidate;
                $label = substr($domain, 0, -strlen($suffix));
                break;
            }
        }
        abort_unless($tld && $label, 422, 'That domain extension is not supported.');

        $pricing = DB::table('remitova_domain_pricing')->where('tld', $tld)->where('is_active', true)->first();
        if (! $pricing || (float) $pricing->registration_price <= 0) {
            return back()->with('error', 'Online domain orders are unavailable for this extension until the administrator enables registrar pricing.');
        }
        if ($request->boolean('auto_renew')) {
            abort_unless(($pricing->registrar_provider ?? null) === 'custom_api' && (float) $pricing->renewal_price > 0,
                422, 'Automatic renewal requires an enabled custom registrar and a renewal price for this TLD.');
            abort_unless(DB::table('remitova_integrations')->where('provider', 'custom_registrar')->where('is_enabled', true)
                ->where(function ($provider) { $provider->whereNull('tenant_id')->orWhere('tenant_id', $this->currentTenantId()); })->exists(),
                422, 'Automatic renewal cannot be enabled until the registrar API is configured for this tenant.');
        }
        if (DB::table('remitova_domains')->where('domain', $domain)->exists()) {
            return back()->with('error', 'This domain is already present in the Remitova customer portfolio.');
        }
        $existingRequest = DB::table('remitova_domain_requests')->where('domain', $domain)
            ->whereNotIn('status', ['rejected', 'cancelled'])->exists();
        if ($existingRequest) return back()->with('info', 'An active order or request already exists for this domain.');

        $availabilityResult = $availability->check($label, $tld);
        if ($availabilityResult['status'] !== 'available') {
            return back()->with('error', 'The registry did not confirm availability. No order or invoice was created; check again or contact support.');
        }

        $userId = (int) auth()->id();
        $tenantId = $this->currentTenantId();
        $currency = strtoupper((string) $pricing->currency);
        $years = max(1, (int) $pricing->min_years);
        $subtotal = round((float) $pricing->registration_price * $years, 2);
        $renewalAmount = round((float) $pricing->renewal_price * $years, 2);
        $tax = app(\App\Services\Remitova\BillingService::class)->quoteTax($subtotal, $this->currentCountryCode());
        $orderNumber = \App\Services\Orders\OrderNumber::next();
        $invoiceNumber = 'INV-DOM-'.strtoupper(Str::random(10));
        $instanceName = $domain.' domain registration';
        $periodStart = now()->toDateString();
        $periodEnd = now()->addYearsNoOverflow($years)->toDateString();
        $registrantContact = Crypt::encryptString(json_encode([
            'name' => $data['registrant_name'], 'organization' => $data['registrant_organization'] ?? null,
            'email' => $data['registrant_email'], 'phone' => $data['registrant_phone'],
            'address' => $data['registrant_address'], 'city' => $data['registrant_city'],
            'region' => $data['registrant_region'] ?? null, 'postal_code' => $data['registrant_postal_code'],
            'country' => strtoupper($data['registrant_country']),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');

        $created = DB::transaction(function () use ($request, $data, $domain, $userId, $tenantId, $currency, $years, $subtotal, $tax, $orderNumber, $invoiceNumber, $instanceName, $periodStart, $periodEnd, $renewalAmount, $registrantContact) {
            $orderId = DB::table('remitova_orders')->insertGetId([
                'number' => $orderNumber, 'user_id' => $userId, 'tenant_id' => $tenantId,
                'status' => 'pending', 'subtotal' => $tax['subtotal'], 'tax_total' => $tax['tax_total'],
                'total' => $tax['total'], 'currency' => $currency,
                'details' => json_encode(['type' => 'domain_registration', 'domain' => $domain, 'years' => $years, 'auto_renew' => $request->boolean('auto_renew'), 'customer_note' => $data['customer_note'] ?? null]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $instanceId = DB::table('remitova_service_instances')->insertGetId([
                'tenant_id' => $tenantId, 'user_id' => $userId, 'order_id' => $orderId, 'name' => $instanceName,
                'domain' => $domain, 'status' => 'pending', 'billing_cycle' => 'annually', 'amount' => $subtotal,
                'currency' => $currency, 'next_due_at' => $periodEnd,
                'configuration' => json_encode(['type' => 'domain_registration', 'years' => $years, 'renewal_amount' => $renewalAmount]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $lines = [['description' => $instanceName.' ('.$years.' year'.($years === 1 ? '' : 's').')', 'quantity' => 1, 'unit_price' => $tax['subtotal'], 'amount' => $tax['subtotal'], 'currency' => $currency]];
            if ($tax['tax_total'] > 0) $lines[] = ['description' => 'Tax ('.number_format($tax['rate_percent'], 2).'%)', 'quantity' => 1, 'unit_price' => $tax['tax_total'], 'amount' => $tax['tax_total'], 'currency' => $currency];
            $invoiceId = DB::table('remitova_invoices')->insertGetId([
                'number' => $invoiceNumber, 'user_id' => $userId, 'tenant_id' => $tenantId,
                'order_id' => $orderId, 'service_instance_id' => $instanceId, 'status' => 'due',
                'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(14)->toDateString(),
                'subtotal' => $tax['subtotal'], 'tax_total' => $tax['tax_total'], 'total' => $tax['total'],
                'amount_paid' => 0, 'currency' => $currency, 'lines' => json_encode($lines),
                'immutable_hash' => hash('sha256', json_encode($lines)),
                'billing_period_start' => $periodStart, 'billing_period_end' => $periodEnd,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $requestId = DB::table('remitova_domain_requests')->insertGetId([
                'tenant_id' => $tenantId, 'user_id' => $userId, 'order_id' => $orderId, 'invoice_id' => $invoiceId,
                'domain' => $domain, 'status' => 'pending', 'customer_note' => $data['customer_note'] ?? null,
                'registrant_contact' => $registrantContact, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as $line) {
                DB::table('remitova_order_items')->insert([
                    'order_id' => $orderId, 'service_instance_id' => $instanceId,
                    'description' => mb_substr((string) $line['description'], 0, 191),
                    'product_type' => str_contains(mb_strtolower((string) $line['description']), 'tax') ? 'tax' : 'domain',
                    'quantity' => max(1, (int) ($line['quantity'] ?? 1)), 'unit_price' => (float) ($line['unit_price'] ?? 0),
                    'amount' => (float) ($line['amount'] ?? 0), 'currency' => strtoupper((string) ($line['currency'] ?? $currency)),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            \App\Services\Orders\OrderLifecycle::recordCreated($orderId, 'pending', 'customer', $userId, null, ['source' => 'storefront', 'type' => 'domain_registration', 'invoice' => $invoiceNumber]);
            DB::table('remitova_audit_logs')->insert([
                'user_id' => $userId, 'tenant_id' => $tenantId, 'action' => 'domain.order_created',
                'subject_type' => 'domain_request', 'subject_id' => $requestId, 'ip_address' => $request->ip(),
                'metadata' => json_encode(['domain' => $domain, 'order' => $orderNumber, 'invoice' => $invoiceNumber]),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['request_id' => $requestId, 'invoice_number' => $invoiceNumber, 'order_id' => $orderId];
        });

        // Every order instance notifies both the client on the order and platform admins.
        app(\App\Services\Orders\OrderNotificationService::class)->notifyOrderCreated((int) $created['order_id'], [
            'invoice_number' => $created['invoice_number'],
            'service_name' => 'Domain registration: '.$domain,
            'url' => url('/invoices'),
        ]);

        app(\App\Services\NotificationTriggerService::class)->fire('domain_request_received', auth()->user(), [
            'domain' => $domain, 'reference' => 'DOM-'.$created['request_id'], 'url' => url('/invoices'),
            'action_label' => 'View domain order and invoice',
        ]);

        return redirect('/invoices')->with('success', 'Domain order created. Pay invoice '.$created['invoice_number'].'.');
    }

    public function show(string $section, ?string $page=null)
    {
        $protected=['admin','tenants','clients','reports','automation','modules','security'];
        if(in_array($section,['orders','billing','invoices','quotes','profile','downloads'],true) && !auth()->check()) return redirect()->route('login');
        if(in_array($section,$protected,true)){
            if(!auth()->check()) return redirect()->route('admin.login');
            abort_unless(auth()->user()->isAdmin(),403);
        }
        $meta=$this->sections[$section] ?? ['Remitova workspace','Manage digital services and platform operations.','PanelsTopLeft'];
        $data=$this->sharedData()+['section'=>$section,'page'=>$page,'title'=>$meta[0],'description'=>$meta[1],'icon'=>$meta[2],'active'=>$section];
        if ($section === 'isp') {
            $data['ispPlatform'] = [
                'enabled' => true,
                'base_url' => rtrim((string) config('app.isp_path', '/isp'), '/'),
                'central_mode' => true,
            ];
            $data['ispPaymentMethods'] = app(PaymentGatewayManager::class)->activeGateways('KES')->values();
            $data['ispIntegrationUnavailable'] = false;
            $data['ispResellerPlans'] = collect();
            $data['ispPackages'] = collect();
            $data['ispActiveSessions'] = collect();
            $data['ispResellerWorkspace'] = false;
            $data['ispResellerSubscription'] = null;
            $data['ispCentralStorefront'] = null;

            // ISP portal tab routing (?tab=) — right tabs for the right routes.
            $ispTab = trim((string) request()->query('tab', 'overview'));
            $data['ispTab'] = in_array($ispTab, ['overview', 'plans', 'packages', 'access', 'billing'], true) ? $ispTab : 'overview';
            // Platform-side (wholesale) billing: Remitova invoices the ISP operator.
            $data['ispInvoices'] = auth()->check()
                ? DB::table('remitova_invoices')->where('user_id', auth()->id())->orderByDesc('id')->limit(20)
                    ->get(['id', 'number', 'status', 'total', 'currency', 'due_at', 'issued_at'])
                : collect();

            try {
                $user = auth()->user();
                $summary = app(\App\Services\Remitova\RemitovaIspClient::class)->portalSummary($user ? [
                    'main_user_id' => (int) $user->id,
                    'email' => (string) $user->email,
                    'email_verified' => $user->email_verified_at !== null,
                ] : []);
                $remote = (array) ($summary['data'] ?? []);
                $data['ispResellerPlans'] = collect($remote['plans'] ?? [])->map(fn ($row) => (object) $row);
                $data['ispPackages'] = collect($remote['packages'] ?? [])->map(fn ($row) => (object) $row);
                $data['ispActiveSessions'] = collect($remote['active_sessions'] ?? [])->map(fn ($row) => (object) $row);
                $data['ispCentralStorefront'] = isset($remote['storefront']) && is_array($remote['storefront'])
                    ? (object) $remote['storefront'] : null;
                $data['ispResellerWorkspace'] = (bool) ($remote['reseller_workspace'] ?? false);
                $data['ispResellerSubscription'] = isset($remote['reseller_subscription']) && is_array($remote['reseller_subscription'])
                    ? (object) $remote['reseller_subscription'] : null;
            } catch (\Throwable $exception) {
                report($exception);
                $data['ispIntegrationUnavailable'] = true;
            }
        }
        $data['services']=Service::with('category')->where('is_published',true)->orderBy('sort_order')->orderByDesc('created_at')->paginate(30);
        // Admins never order for themselves: storefront order forms become
        // "order on behalf of client" selectors (order belongs to the client).
        $data['orderClients'] = collect();
        if (auth()->check() && auth()->user()->isAdmin()) {
            $data['orderClients'] = \App\Models\User::query()
                ->whereNotIn('role', ['admin', 'super_admin', 'superadmin', 'support', 'support_staff'])
                ->orderBy('name')->limit(300)->get(['id', 'name', 'email']);
        }
        $packageQuery = ServicePackage::query()->with('category')->where('is_active', true);
        if ($section === 'packages') {
            $packageQuery->whereNotIn('package_type', HostingProductTypes::TYPES);
            // Storefront packages are displayed in their respective category tabs.
            $activeTab = trim((string) request()->query('tab', ''));
            $data['activePackageTab'] = $activeTab;
            $tabPackages = ServicePackage::query()->with('category')->where('is_active', true)
                ->whereNotIn('package_type', HostingProductTypes::TYPES)->get();
            $data['packageTabs'] = $tabPackages->groupBy(fn ($p) => (string) ($p->category?->slug ?: 'other'))
                ->map(fn ($group, $slug) => [
                    'slug' => $slug,
                    'name' => $slug === 'other' ? 'Other packages' : (string) ($group->first()->category?->name ?: ucfirst($slug)),
                    'count' => $group->count(),
                ])->sortBy('name')->values();
            $data['packageTabsTotal'] = $tabPackages->count();
            if ($activeTab !== '' && $activeTab !== 'all') {
                $packageQuery->whereHas('category', fn ($q) => $q->where('slug', $activeTab));
            }
        }
        $data['packages'] = $packageQuery->orderBy('sort_order')->orderByDesc('is_featured')->paginate(30);
        if ($section === 'projects') {
            $projectTypes = ['website', 'ecommerce', 'software', 'mobile-app'];
            $data['projectPackages'] = ServicePackage::query()->with('category')->where('is_active', true)
                ->whereIn('package_type', $projectTypes)->orderBy('sort_order')->orderBy('price')->limit(12)->get();
            $this->applyRegionalPrices($data['projectPackages']);
            $requestedPackage = trim((string) request()->query('package', ''));
            $data['selectedProjectPackage'] = $requestedPackage === '' ? null
                : $data['projectPackages']->firstWhere('slug', $requestedPackage);
            $data['selectedProjectType'] = match ($data['selectedProjectPackage']?->package_type) {
                'website', 'ecommerce' => 'Website or ecommerce',
                'mobile-app' => 'Mobile application',
                'software' => 'Business software',
                default => null,
            };
        }
        $data['categories']=ServiceCategory::where('is_active',true)->orderBy('sort_order')->limit(24)->get();
        $data['catalogCount']=(int)DB::table('services')->where('is_published',true)->count();
        $data['category']=null;
        if($section==='services' && $page){
            $data['category']=ServiceCategory::where('slug',$page)->firstOrFail();
            $data['services']=Service::with('category')->where('is_published',true)->where('category_id',$data['category']->id)->orderBy('name')->paginate(30);
        }
        $this->applyRegionalPrices($data['services']->getCollection());
        $this->applyRegionalPrices($data['packages']->getCollection());
        $data['hostingPackages'] = collect();
        if ($section === 'hosting') {
            $tenantId = $this->currentTenantId();
            $hostingPackages = ServicePackage::query()->where('is_active', true)
                ->whereIn('package_type', HostingProductTypes::TYPES)->orderBy('sort_order')->orderBy('name')->get();
            $mappedServerIds = $hostingPackages->pluck('hosting_server_id')->filter()->unique()->values();
            $availableServers = $mappedServerIds->isEmpty() ? collect() : DB::table('remitova_servers')->whereIn('id', $mappedServerIds)
                ->where('status', 'active')->where(function ($query) use ($tenantId) {
                    $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
                })->get()->keyBy('id');
            $data['hostingPackages'] = $hostingPackages->filter(function ($package) use ($availableServers) {
                if (! $package->hosting_server_id) return true;
                $server = $availableServers->get($package->hosting_server_id);
                if (! $server || ! in_array($server->module, ['manual', 'cpanel', 'custom_api', 'hostinger', 'cyberpanel'], true)) return false;
                if (in_array($server->module, ['cpanel', 'custom_api', 'hostinger'], true)
                    && trim((string) $package->provisioning_plan) === '') return false;
                return ! in_array($server->module, ['cpanel', 'hostinger'], true) || $package->package_type === 'hosting';
            })->values();
            foreach ($data['hostingPackages'] as $hostingPackage) {
                $hostingServer = $hostingPackage->hosting_server_id ? $availableServers->get($hostingPackage->hosting_server_id) : null;
                $hostingPackage->setAttribute('hosting_server_module', $hostingServer?->module ?? 'manual');
                $hostingPackage->setAttribute('hosting_auto_provision', (bool) ($hostingServer?->auto_provision ?? false));
            }
            $data['hostingCountryCode'] = $this->currentCountryCode();
            $this->applyRegionalPrices($data['hostingPackages']);
        }
        $data['orders']=collect();
        $data['invoices']=collect();
        $data['briefs']=collect();
        $data['serviceInstances']=collect();
        $data['hostingTab']='overview';
        $data['hostingInvoices']=collect();
        $data['hostingPlanChanges']=collect();
        $data['hostingGatewaysByCurrency']=[];
        $data['hostingCounts']=collect();
        $data['hostingUpcoming']=collect();
        $data['usageHistory']=collect();
        $data['hostingTickets']=collect();
        $data['tickets']=collect();
        $data['domains']=collect();
        $data['domainRequests']=collect();
        $data['domainPrices']=collect();
        $data['seoProjects']=collect();
        $data['seoProducts']=collect();
        $data['seoOrders']=collect();
        $data['seoProviderEnabled']=false;
        $data['invoiceGateways']=collect();
        $data['creditAccounts']=collect();
        $data['creditLedger']=collect();
        $data['transactions']=collect();
        $data['accountMetrics']=['open_balance'=>0,'open_balance_currency'=>null,'open_balance_multiple_currencies'=>false,'paid_this_month'=>0,'paid_this_month_currency'=>null,'paid_multiple_currencies'=>false,'active_orders'=>0,'credits'=>0];
        $data['orderHistories']=collect();
        $data['entitlements']=collect();
        if(auth()->check() && in_array($section,['orders','billing','invoices','quotes','downloads'],true)){
            $userId=auth()->id();
            $data['orders']=DB::table('remitova_orders')->where('user_id',$userId)->latest()->limit(50)->get();
            $data['invoices']=DB::table('remitova_invoices')->where('user_id',$userId)->latest()->limit(50)->get();
            if($section==='orders' && $data['orders']->isNotEmpty() && DB::getSchemaBuilder()->hasTable('remitova_order_status_history')){
                $data['orderHistories']=DB::table('remitova_order_status_history')
                    ->whereIn('order_id',$data['orders']->pluck('id'))->orderBy('id')->get()->groupBy('order_id');
            }
            if($section==='downloads' && DB::getSchemaBuilder()->hasTable('remitova_entitlements')){
                $data['entitlements']=DB::table('remitova_entitlements')->where('user_id',$userId)
                    ->orderByDesc('granted_at')->orderByDesc('id')->limit(100)->get();
            }
            $briefQuery=DB::table('remitova_project_briefs')->where('user_id',$userId);
            $tenantId=$this->currentTenantId();
            $tenantId ? $briefQuery->where('tenant_id',$tenantId) : $briefQuery->whereNull('tenant_id');
            $data['briefs']=$briefQuery->latest()->limit(50)->get();
            $data['projectProposals'] = $section === 'quotes' && $data['briefs']->isNotEmpty()
                ? DB::table('remitova_project_proposals')->where('tenant_id', $tenantId)
                    ->whereIn('project_brief_id', $data['briefs']->pluck('id'))->orderBy('version')->get()
                    ->each(function ($proposal) {
                        $proposal->line_items_data = json_decode((string) $proposal->line_items, true) ?: [];
                        $proposal->assumptions_data = json_decode((string) $proposal->assumptions, true) ?: [];
                        $proposal->exclusions_data = json_decode((string) $proposal->exclusions, true) ?: [];
                    })->groupBy('project_brief_id')
                : collect();
            $data['projectQuoteDecisions'] = $section === 'quotes' && $data['briefs']->isNotEmpty()
                ? DB::table('remitova_project_quote_decisions')->where('tenant_id', $tenantId)
                    ->whereIn('project_brief_id', $data['briefs']->pluck('id'))->get()->each(function ($decision) {
                        $decision->proposal_snapshot_data = json_decode((string) $decision->proposal_snapshot, true) ?: [];
                    })->keyBy('project_brief_id')
                : collect();
            $balanceByCurrency=DB::table('remitova_invoices')->where('user_id',$userId)->whereIn('status',['sent','due','unpaid','partial','overdue'])->select('currency')->selectRaw('COALESCE(SUM(total-amount_paid),0) as amount')->groupBy('currency')->get();
            $paidByCurrency=DB::table('remitova_transactions')->where('user_id',$userId)->whereIn('status',['paid','success','completed'])->where('created_at','>=',now()->startOfMonth())->select('currency')->selectRaw('COALESCE(SUM(amount),0) as amount')->groupBy('currency')->get();
            $singleBalance=$balanceByCurrency->count()===1?$balanceByCurrency->first():null;
            $singlePaid=$paidByCurrency->count()===1?$paidByCurrency->first():null;
            $data['accountMetrics']=[
                'open_balance'=>$singleBalance?(float)$singleBalance->amount:0.0,
                'open_balance_currency'=>$singleBalance?strtoupper((string)$singleBalance->currency):null,
                'open_balance_multiple_currencies'=>$balanceByCurrency->count()>1,
                'paid_this_month'=>$singlePaid?(float)$singlePaid->amount:0.0,
                'paid_this_month_currency'=>$singlePaid?strtoupper((string)$singlePaid->currency):null,
                'paid_multiple_currencies'=>$paidByCurrency->count()>1,
                'active_orders'=>(int)DB::table('remitova_orders')->where('user_id',$userId)->whereIn('status',['processing','in_progress','active'])->count(),
                'credits'=>0,
            ];
        }
        if($section==='domains') $data['domainPrices']=DB::table('remitova_domain_pricing')->where('is_active',true)->orderBy('tld')->get();
        if(auth()->check()){
            $userId=auth()->id();
            if($section==='hosting') {
                $tenantId = $this->currentTenantId();
                $data['hostingTab'] = in_array(request()->query('tab'), ['overview', 'services', 'plans', 'usage', 'billing', 'support'], true)
                    ? request()->query('tab') : 'overview';
                $data['serviceInstances']=DB::table('remitova_service_instances')
                    ->leftJoin('remitova_servers','remitova_servers.id','=','remitova_service_instances.server_id')
                    ->leftJoin('service_packages as hosting_instance_packages','hosting_instance_packages.id','=','remitova_service_instances.package_id')
                    ->where('remitova_service_instances.user_id',$userId)
                    ->where('remitova_service_instances.tenant_id',$tenantId)
                    ->select('remitova_service_instances.*','remitova_servers.module as server_module','hosting_instance_packages.package_type as instance_package_type')
                    ->latest('remitova_service_instances.created_at')->paginate(20);
                foreach ($data['serviceInstances']->getCollection() as $hostingInstance) {
                    $hostingInstance->hosting_upgrade_options = $this->hostingUpgradeOptions(
                        $hostingInstance, $data['hostingPackages'], (string) ($data['hostingCountryCode'] ?? $this->currentCountryCode())
                    );
                }
                $allServices = DB::table('remitova_service_instances')->where('user_id', $userId)->where('tenant_id', $tenantId);
                $instanceIds = (clone $allServices)->pluck('id');
                $orderIds = (clone $allServices)->whereNotNull('order_id')->pluck('order_id')->unique();
                $data['hostingCounts'] = (clone $allServices)->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
                $data['hostingUpcoming'] = (clone $allServices)->whereNotNull('next_due_at')->whereNotIn('status', ['terminated', 'cancelled'])->orderBy('next_due_at')->limit(6)->get();
                $data['hostingInvoices'] = DB::table('remitova_invoices')->where('user_id', $userId)->where('tenant_id', $tenantId)
                    ->where(function ($query) use ($instanceIds, $orderIds) {
                        if ($instanceIds->isNotEmpty()) $query->whereIn('service_instance_id', $instanceIds);
                        if ($orderIds->isNotEmpty()) $query->orWhereIn('order_id', $orderIds);
                        if ($instanceIds->isEmpty() && $orderIds->isEmpty()) $query->whereRaw('1 = 0');
                    })->latest('created_at')->limit(50)->get();
                $data['usageHistory'] = $instanceIds->isNotEmpty()
                    ? DB::table('remitova_service_usage')->join('remitova_service_instances as usage_instances', 'usage_instances.id', '=', 'remitova_service_usage.service_instance_id')
                        ->where('usage_instances.user_id', $userId)->where('usage_instances.tenant_id', $tenantId)
                        ->select('remitova_service_usage.*', 'usage_instances.name as service_name')
                        ->latest('remitova_service_usage.captured_at')->limit(100)->get()
                    : collect();
                $data['hostingPlanChanges'] = DB::table('remitova_hosting_plan_changes')
                    ->join('service_packages as requested_hosting_plan', 'requested_hosting_plan.id', '=', 'remitova_hosting_plan_changes.to_package_id')
                    ->leftJoin('remitova_invoices', 'remitova_invoices.id', '=', 'remitova_hosting_plan_changes.invoice_id')
                    ->where('remitova_hosting_plan_changes.user_id', $userId)->where('remitova_hosting_plan_changes.tenant_id', $tenantId)
                    ->select('remitova_hosting_plan_changes.*', 'requested_hosting_plan.name as requested_plan_name', 'remitova_invoices.number as invoice_number')
                    ->latest('remitova_hosting_plan_changes.created_at')->limit(20)->get();
                $data['hostingTickets'] = DB::table('remitova_tickets')->where('user_id', $userId)->where('tenant_id', $tenantId)->latest('updated_at')->limit(10)->get();
                $data['creditAccounts'] = DB::table('remitova_credit_accounts')->where('user_id', $userId)->where('balance', '>', 0)->orderBy('currency')->get();
                $data['creditLedger'] = DB::table('remitova_credit_ledger')->where('user_id', $userId)->latest()->limit(20)->get();
                $billingCurrency = (string) ($data['hostingInvoices']->first()->currency ?? $this->currentCurrency());
                $gatewayManager = app(PaymentGatewayManager::class);
                $data['invoiceGateways'] = $gatewayManager->activeGateways($billingCurrency);
                foreach ($data['hostingInvoices']->pluck('currency')->map(fn ($currency) => strtoupper((string) $currency))->unique() as $invoiceCurrency) {
                    $data['hostingGatewaysByCurrency'][$invoiceCurrency] = $gatewayManager->activeGateways($invoiceCurrency);
                }
                if($data['serviceInstances']->getCollection()->isNotEmpty()) {
                    $pageInstanceIds=$data['serviceInstances']->getCollection()->pluck('id');
                    $usageIds=DB::table('remitova_service_usage')->whereIn('service_instance_id',$pageInstanceIds)
                        ->selectRaw('MAX(id) as id')->groupBy('service_instance_id')->pluck('id');
                    $usageByInstance=DB::table('remitova_service_usage')->whereIn('id',$usageIds)->get()->keyBy('service_instance_id');
                    foreach($data['serviceInstances']->getCollection() as $instance) {
                        $instance->usage_metrics=$usageByInstance->get($instance->id)?->metrics;
                        $instance->usage_captured_at=$usageByInstance->get($instance->id)?->captured_at;
                    }
                }
            }
            if($section==='domains'){
                $tenantId=$this->currentTenantId();
                $domains=DB::table('remitova_domains')->where('user_id',$userId);
                $requests=DB::table('remitova_domain_requests')->where('user_id',$userId);
                $tenantId ? $domains->where('tenant_id',$tenantId) : $domains->whereNull('tenant_id');
                $tenantId ? $requests->where('tenant_id',$tenantId) : $requests->whereNull('tenant_id');
                $data['domains']=$domains->latest()->get();
                $data['domainRequests']=$requests->latest()->limit(20)->get();
            }
            if($section==='support') $data['tickets']=DB::table('remitova_tickets')->where('user_id',$userId)->where('tenant_id',$this->currentTenantId())->latest()->limit(30)->get();
            if($section==='projects') {
                $briefQuery=DB::table('remitova_project_briefs')->where('user_id',$userId);
                $tenantId=$this->currentTenantId();
                $tenantId ? $briefQuery->where('tenant_id',$tenantId) : $briefQuery->whereNull('tenant_id');
                $data['briefs']=$briefQuery->latest()->limit(20)->get();
                $lifecycleQuery=DB::table('remitova_project_lifecycle_events')->whereIn('project_brief_id',$data['briefs']->pluck('id'));
                $tenantId ? $lifecycleQuery->where('tenant_id',$tenantId) : $lifecycleQuery->whereNull('tenant_id');
                $data['projectLifecycleEvents']=$data['briefs']->isEmpty()?collect():$lifecycleQuery->orderBy('created_at')->get()->groupBy('project_brief_id');
                $feedbackQuery=DB::table('remitova_project_milestone_feedback')->whereIn('project_brief_id',$data['briefs']->pluck('id'));
                $tenantId ? $feedbackQuery->where('tenant_id',$tenantId) : $feedbackQuery->whereNull('tenant_id');
                $data['projectMilestoneFeedback']=$data['briefs']->isEmpty()?collect():$feedbackQuery->orderBy('submitted_at')->get()->groupBy('milestone_id');
                $milestonesQuery=DB::table('remitova_project_milestones')->whereIn('project_brief_id',$data['briefs']->pluck('id'));
                $tenantId ? $milestonesQuery->where('tenant_id',$tenantId) : $milestonesQuery->whereNull('tenant_id');
                $data['projectMilestones']=$data['briefs']->isEmpty()?collect():$milestonesQuery->orderBy('sort_order')->orderBy('id')->get()->groupBy('project_brief_id');
                $milestoneFilesQuery=DB::table('remitova_project_milestone_files')->whereNull('deleted_at')->whereNull('storage_deleted_at')->where('scan_status','clean')->whereIn('project_brief_id',$data['briefs']->pluck('id'));
                $tenantId ? $milestoneFilesQuery->where('tenant_id',$tenantId) : $milestoneFilesQuery->whereNull('tenant_id');
                $data['projectMilestoneFiles']=$data['briefs']->isEmpty()?collect():$milestoneFilesQuery->orderBy('created_at')->get()->groupBy('milestone_id');
                $milestoneVersionsQuery=DB::table('remitova_project_milestone_versions')->whereIn('project_brief_id',$data['briefs']->pluck('id'));
                $tenantId ? $milestoneVersionsQuery->where('tenant_id',$tenantId) : $milestoneVersionsQuery->whereNull('tenant_id');
                $data['projectMilestoneVersions']=$data['briefs']->isEmpty()?collect():$milestoneVersionsQuery->orderBy('revision')->get()->groupBy('milestone_id');
            }
            if($section==='seo') {
                $projects = DB::table('remitova_seo_projects')->where('user_id', $userId);
                $tenantId = $this->currentTenantId();
                $data['seoProviderEnabled'] = app(\App\Services\Remitova\DataForSeoClient::class)->configuration($tenantId) !== null;
                $tenantId ? $projects->where('tenant_id', $tenantId) : $projects->whereNull('tenant_id');
                $data['seoProjects'] = $projects->latest()->limit(30)->get();
                foreach ($data['seoProjects'] as $seoProject) {
                    $projectSettings = json_decode((string) $seoProject->settings, true) ?: [];
                    $seoProject->latest_rank_checks = array_slice(array_values($projectSettings['rank_checks'] ?? []), 0, 5);
                }
                $data['seoProducts'] = DB::table('remitova_seo_products')->where('is_active', true)
                    ->where(function ($query) use ($tenantId) {
                        $tenantId ? $query->where('tenant_id', $tenantId)->orWhereNull('tenant_id') : $query->whereNull('tenant_id');
                    })->orderBy('retail_price')->get();
                $data['seoOrders'] = DB::table('remitova_seo_orders')
                    ->leftJoin('remitova_seo_products', 'remitova_seo_products.id', '=', 'remitova_seo_orders.product_id')
                    ->leftJoin('remitova_invoices', 'remitova_invoices.id', '=', 'remitova_seo_orders.invoice_id')
                    ->join('remitova_seo_projects', 'remitova_seo_projects.id', '=', 'remitova_seo_orders.seo_project_id')
                    ->where('remitova_seo_orders.user_id', $userId)
                    ->where(function ($query) use ($tenantId) {
                        $tenantId ? $query->where('remitova_seo_orders.tenant_id', $tenantId) : $query->whereNull('remitova_seo_orders.tenant_id');
                    })->latest('remitova_seo_orders.created_at')->limit(30)
                    ->get(['remitova_seo_orders.*', 'remitova_seo_products.name as product_name', 'remitova_seo_projects.domain', 'remitova_invoices.number as invoice_number', 'remitova_invoices.status as invoice_status']);
                foreach ($data['seoOrders'] as $seoOrder) {
                    $seoOrder->report = json_decode((string) $seoOrder->result, true) ?: null;
                    $seoOrder->campaign = json_decode((string) ($seoOrder->campaign_request ?? ''), true) ?: null;
                    $seoOrder->indexerReport = json_decode((string) ($seoOrder->indexer_result ?? ''), true) ?: null;
                }
            }
            if(in_array($section,['billing','invoices'],true)){
                $billingCurrency=(string)(DB::table('remitova_invoices')->where('user_id',$userId)->latest('created_at')->value('currency')??$this->currentCurrency());
                $data['invoiceGateways']=app(PaymentGatewayManager::class)->activeGateways($billingCurrency);
                $data['creditAccounts']=DB::table('remitova_credit_accounts')->where('user_id',$userId)->where('balance','>',0)->orderBy('currency')->get();
                $data['creditLedger']=DB::table('remitova_credit_ledger')->where('user_id',$userId)->latest()->limit(30)->get();
                $data['transactions']=DB::table('remitova_transactions')->where('user_id',$userId)->latest()->limit(50)->get();
            }
        }
        $data['counts']=[
            'clients'=>DB::table('users')->whereIn('role',['user','client'])->count(),
            'orders'=>DB::table('remitova_orders')->count(),
            'invoices'=>DB::table('remitova_invoices')->count(),
            'tickets'=>DB::table('remitova_tickets')->whereIn('status',['open','in_progress'])->count(),
        ];
        return view('remitova.section',$data);
    }

    public function submitOrder(Request $request)
    {
        $data=$request->validate([
            'service_id'=>'nullable|required_without:package_id|integer|exists:services,id',
            'package_id'=>'nullable|required_without:service_id|integer|exists:service_packages,id',
            'domain'=>'nullable|string|max:253|regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            'details'=>'nullable|string|max:4000',
        ]);
        $actor = auth()->user();
        $orderUserId = (int) $actor->id;
        $onBehalfClient = null;
        if ($actor->isAdmin()) {
            // Admins cannot order for themselves — orders are only created on
            // behalf of a client account; the order + invoice belong to the client.
            $request->validate(['client_id' => 'required|integer|exists:users,id']);
            $onBehalfClient = \App\Models\User::findOrFail((int) $request->input('client_id'));
            abort_if($onBehalfClient->isAdmin(), 422, 'Select a non-admin client account — admins cannot hold orders.');
            $orderUserId = (int) $onBehalfClient->id;
        }
        $service=null;$package=null;
        if(!empty($data['service_id'])) $service=Service::where('is_published',true)->findOrFail($data['service_id']);
        if(!empty($data['package_id'])) $package=ServicePackage::query()->where('is_active',true)->findOrFail($data['package_id']);
        if($service) $this->applyRegionalPrice($service);
        if($package) $this->applyRegionalPrice($package);
        $isInfrastructurePackage = $package && HostingProductTypes::supports((string) $package->package_type);
        $hostingServerId = $isInfrastructurePackage ? $package->hosting_server_id : null;
        $tenantId = $this->currentTenantId();
        $hostingServer = $hostingServerId ? DB::table('remitova_servers')->where('id', $hostingServerId)->first() : null;
        abort_if($hostingServerId && (! $hostingServer || $hostingServer->status !== 'active'
            || ($hostingServer->tenant_id && (int) $hostingServer->tenant_id !== (int) $tenantId)
            || ! in_array($hostingServer->module, ['manual', 'cpanel', 'custom_api', 'hostinger', 'cyberpanel'], true)
            || (in_array($hostingServer->module, ['cpanel', 'hostinger'], true) && $package->package_type !== 'hosting')),
            422, 'The selected hosting server is unavailable or incompatible with this product.');
        abort_if($hostingServer && in_array($hostingServer->module, ['cpanel', 'custom_api', 'hostinger'], true)
            && trim((string) ($package->provisioning_plan ?? '')) === '', 422,
            'Map this product to an exact provider plan before ordering it on an API-connected server.');
        if (in_array($hostingServer?->module, ['cpanel', 'hostinger'], true) && empty($data['domain'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'A domain is required for this hosting setup.']);
        }
        if ($hostingServer?->module === 'hostinger' && str_starts_with(strtolower((string) ($data['domain'] ?? '')), 'www.')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Hostinger requires the root domain or a single subdomain without a www prefix.']);
        }
        if ($package && in_array($package->package_type, ['hosting', 'reseller_hosting'], true) && empty($data['domain'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Enter the domain this hosting package should provision.']);
        }
        $instanceConfiguration = ['order_number' => 'pending'];
        if ($isInfrastructurePackage) {
            $instanceConfiguration['product_type'] = $package->package_type;
            if ($package->provisioning_plan) {
                $instanceConfiguration[$hostingServer?->module === 'cpanel' ? 'cpanel_plan' : 'reseller_plan'] = $package->provisioning_plan;
            }
            if (is_array($package->limits) && $package->limits !== []) {
                $instanceConfiguration['hosting_limits'] = $package->limits;
            }
        }
        $itemName=$service?->name ?? $package->name;
        $price=(float)($service?->starting_price ?? $package->price);
        $currency=strtoupper($service?->currency ?? $package->currency ?? $this->currentCurrency());
        $cycle=$package?->billing_cycle ?? ($service?->service_type==='recurring'?'monthly':'one_time');
        $countryCode=$this->currentCountryCode();
        $tax=app(\App\Services\Remitova\BillingService::class)->quoteTax($price,$countryCode);
        $number=\App\Services\Orders\OrderNumber::next();
        $instanceConfiguration['order_number'] = $number;
        $invoiceNumber='INV-'.strtoupper(Str::random(10));
        $recurring=BillingCycle::isRecurring($cycle);
        $periodStart=now()->toDateString();
        $periodEnd=BillingCycle::periodEnd(now(),$cycle)?->toDateString();
        $invoiceId=null;
        $createdOrderId=null;
        DB::transaction(function()use($request,$data,$service,$package,$itemName,$price,$currency,$cycle,$tax,$number,$invoiceNumber,$recurring,$periodStart,$periodEnd,$hostingServerId,$instanceConfiguration,$orderUserId,&$invoiceId,&$createdOrderId){
            $orderId=DB::table('remitova_orders')->insertGetId([
                'number'=>$number,'user_id'=>$orderUserId,'tenant_id'=>$this->currentTenantId(),
                'service_id'=>$service?->id,'package_id'=>$package?->id,'status'=>'pending',
                'subtotal'=>$tax['subtotal'],'tax_total'=>$tax['tax_total'],'total'=>$tax['total'],'currency'=>$currency,
                'details'=>json_encode(['notes'=>$data['details']??null,'requested_domain'=>isset($data['domain'])?strtolower($data['domain']):null]),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $createdOrderId = $orderId;
            $instanceId=DB::table('remitova_service_instances')->insertGetId([
                'tenant_id'=>$this->currentTenantId(),'user_id'=>$orderUserId,'order_id'=>$orderId,
                'service_id'=>$service?->id,'package_id'=>$package?->id,'server_id'=>$hostingServerId,'name'=>$itemName,
                'domain'=>isset($data['domain'])?strtolower($data['domain']):null,'status'=>'pending',
                'billing_cycle'=>$cycle,'amount'=>$price,'currency'=>$currency,
                'next_due_at'=>$recurring?$periodEnd:null,'configuration'=>json_encode($instanceConfiguration),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $lines=[['description'=>$itemName,'quantity'=>1,'unit_price'=>$tax['subtotal'],'amount'=>$tax['subtotal'],'currency'=>$currency]];
            if($tax['tax_total']>0)$lines[]=['description'=>'Tax ('.number_format($tax['rate_percent'],2).'%)','quantity'=>1,'unit_price'=>$tax['tax_total'],'amount'=>$tax['tax_total'],'currency'=>$currency];
            $invoiceId=DB::table('remitova_invoices')->insertGetId([
                'number'=>$invoiceNumber,'user_id'=>$orderUserId,'tenant_id'=>$this->currentTenantId(),
                'order_id'=>$orderId,'service_instance_id'=>$instanceId,'status'=>$tax['total']<=0?'paid':'due','issued_at'=>now()->toDateString(),
                'due_at'=>now()->addDays(14)->toDateString(),'subtotal'=>$tax['subtotal'],'tax_total'=>$tax['tax_total'],
                'total'=>$tax['total'],'amount_paid'=>0,'currency'=>$currency,'lines'=>json_encode($lines),
                'immutable_hash'=>hash('sha256',json_encode($lines)),'billing_period_start'=>$periodStart,
                'billing_period_end'=>$periodEnd,'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($lines as $line){
                DB::table('remitova_order_items')->insert([
                    'order_id'=>$orderId,'service_instance_id'=>$instanceId,
                    'description'=>mb_substr((string)$line['description'],0,191),
                    'product_type'=>str_contains(mb_strtolower((string)$line['description']),'tax')?'tax':'service',
                    'quantity'=>max(1,(int)($line['quantity']??1)),'unit_price'=>(float)($line['unit_price']??0),
                    'amount'=>(float)($line['amount']??0),'currency'=>strtoupper((string)($line['currency']??$currency)),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            \App\Services\Orders\OrderLifecycle::recordCreated($orderId,'pending','customer',(int)auth()->id(),auth()->user()?->email,['source'=>'storefront','invoice'=>$invoiceNumber,'on_behalf_of_client'=>$orderUserId !== (int)auth()->id() ? $orderUserId : null]);
            DB::table('remitova_audit_logs')->insert([
                'user_id'=>auth()->id(),'tenant_id'=>$this->currentTenantId(),'action'=>'order.created',
                'subject_type'=>'order','subject_id'=>$orderId,'ip_address'=>$request->ip(),
                'metadata'=>json_encode(['number'=>$number,'invoice'=>$invoiceNumber,'instance_id'=>$instanceId]),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        if ($tax['total'] <= 0 && $hostingServer && (bool) $hostingServer->auto_provision && $createdOrderId) {
            \App\Jobs\ProvisionPaidHostingOrder::dispatch((int) $createdOrderId);
        }
        app(\App\Services\NotificationTriggerService::class)->fire('service_order_received',auth()->user(),[
            'order_number'=>$number,'service_name'=>$itemName,'amount'=>number_format((float)($tax['total']??$price),2),'currency'=>$currency,
            'invoice_number'=>$invoiceNumber,'url'=>url('/invoices'),'action_label'=>'View invoice',
        ]);
        // Every order instance notifies BOTH the client on the order and platform admins.
        app(\App\Services\Orders\OrderNotificationService::class)->notifyOrderCreated((int) $createdOrderId, [
            'invoice_number' => $invoiceNumber,
            'service_name' => $itemName,
        ]);
        if ($onBehalfClient) {
            return redirect('/admin/remitova/orders')->with('success','Order '.$number.' created for '.$onBehalfClient->name.' ('.$onBehalfClient->email.'). Invoice '.$invoiceNumber.' belongs to the client account and the client has been notified.');
        }
        return redirect('/invoices')->with('success','Order '.$number.' is awaiting review. Invoice '.$invoiceNumber.' is available for payment.');
    }

    public function requestHostingPlanChange(Request $request, int $id)
    {
        $data = $request->validate(['target_package_id' => 'required|integer|exists:service_packages,id']);
        $tenantId = $this->currentTenantId();
        $instance = DB::table('remitova_service_instances')->where('id', $id)
            ->where('user_id', auth()->id())->where('tenant_id', $tenantId)->first();
        abort_unless($instance, 404);
        abort_unless($instance->status === 'active', 409, 'Only active services can request an online plan upgrade.');
        abort_unless(BillingCycle::isRecurring((string) $instance->billing_cycle)
            && $instance->next_due_at, 422, 'A current recurring billing period is required for an online prorated upgrade.');
        $server = $instance->server_id ? DB::table('remitova_servers')->where('id', $instance->server_id)->first() : null;
        abort_unless($server && $server->status === 'active' && in_array($server->module, ['cpanel', 'custom_api'], true)
            && (! $server->tenant_id || (int) $server->tenant_id === (int) $tenantId),
            422, 'This service does not have an active supported provider connection for online plan changes.');
        $currentPackage = $instance->package_id ? DB::table('service_packages')->where('id', $instance->package_id)->first() : null;
        $targetPackage = DB::table('service_packages')->where('id', $data['target_package_id'])
            ->where('is_active', true)->where('hosting_server_id', $server->id)->first();
        abort_unless($currentPackage && $targetPackage
            && HostingProductTypes::supports((string) $currentPackage->package_type)
            && $targetPackage->package_type === $currentPackage->package_type
            && trim((string) $targetPackage->provisioning_plan) !== '',
            422, 'Choose an active catalog plan mapped to the same server and product type.');
        abort_if($server->module === 'cpanel' && $targetPackage->package_type !== 'hosting', 422,
            'cPanel plan changes are limited to shared hosting products.');
        abort_if($targetPackage->billing_cycle !== $instance->billing_cycle, 422,
            'Online upgrades must retain the current billing cycle. Contact support for a cycle change.');
        abort_if(DB::table('remitova_hosting_plan_changes')->where('service_instance_id', $instance->id)
            ->whereNotIn('status', ['applied', 'cancelled'])->exists(), 409,
            'A prior plan change is still pending, processing or needs staff review.');
        abort_if(DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
            ->whereIn('status', ['due', 'unpaid', 'partial', 'overdue'])->exists(), 422,
            'Pay existing hosting invoices before requesting an online plan upgrade.');

        $targetAmount = (float) $targetPackage->price;
        $sourceCurrency = strtoupper((string) ($targetPackage->currency ?: 'USD'));
        $regionalPrices = json_decode((string) ($targetPackage->regional_prices ?? ''), true) ?: [];
        $countryCode = $this->currentCountryCode();
        $regionalPrice = $regionalPrices[$countryCode] ?? $regionalPrices['GLOBAL'] ?? null;
        if (is_array($regionalPrice) && isset($regionalPrice['price'], $regionalPrice['currency'])) {
            $targetAmount = (float) $regionalPrice['price'];
            $sourceCurrency = strtoupper((string) $regionalPrice['currency']);
        }
        $converted = Currency::convert($targetAmount, $sourceCurrency, strtoupper((string) $instance->currency));
        abort_unless(strtoupper((string) $converted['currency']) === strtoupper((string) $instance->currency), 422,
            'The required currency conversion rate is unavailable. Contact billing support before changing plans.');
        $targetAmount = (float) $converted['amount'];
        $targetCurrency = strtoupper((string) $converted['currency']);
        $cycleDifference = round($targetAmount - (float) $instance->amount, 2);
        abort_if($cycleDifference <= 0, 422, 'This plan is not a price increase. Downgrades and refunds are reviewed by support.');

        $periodEnd = \Illuminate\Support\Carbon::parse($instance->next_due_at);
        abort_if($periodEnd->lte(now()), 422, 'The current hosting period has ended. Pay the renewal invoice before changing plans.');
        $periodStart = BillingCycle::periodStart($periodEnd, (string) $instance->billing_cycle);
        abort_unless($periodStart, 422, 'The service billing cycle is not supported for prorated upgrades.');
        $periodSeconds = max(1, $periodEnd->getTimestamp() - $periodStart->getTimestamp());
        $remainingSeconds = max(0, min($periodSeconds, $periodEnd->getTimestamp() - now()->getTimestamp()));
        $proratedSubtotal = round($cycleDifference * $remainingSeconds / $periodSeconds, 2);
        $tenantCountry = $tenantId ? DB::table('tenants')->where('id', $tenantId)->value('country_code') : null;
        $tax = app(\App\Services\Remitova\BillingService::class)->quoteTax($proratedSubtotal, (string) ($tenantCountry ?: $countryCode));
        $invoiceNumber = 'INV-'.strtoupper(Str::random(10));
        $changeId = DB::transaction(function () use ($request, $instance, $currentPackage, $targetPackage, $targetAmount, $targetCurrency, $periodStart, $periodEnd, $remainingSeconds, $periodSeconds, $tax, $invoiceNumber, $tenantId, $server) {
            $lockedInstance = DB::table('remitova_service_instances')->where('id', $instance->id)
                ->where('user_id', auth()->id())->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($lockedInstance && $lockedInstance->status === 'active'
                && (int) ($lockedInstance->package_id ?? 0) === (int) $currentPackage->id
                && (int) ($lockedInstance->server_id ?? 0) === (int) $server->id
                && $lockedInstance->billing_cycle === $instance->billing_cycle
                && abs((float) $lockedInstance->amount - (float) $instance->amount) < 0.005
                && strtoupper((string) $lockedInstance->currency) === strtoupper((string) $instance->currency)
                && (string) $lockedInstance->next_due_at === (string) $instance->next_due_at,
                409, 'The hosting service changed before checkout. Refresh and try again.');
            $lockedTarget = DB::table('service_packages')->where('id', $targetPackage->id)->lockForUpdate()->first();
            abort_unless($lockedTarget && (bool) $lockedTarget->is_active
                && (int) $lockedTarget->hosting_server_id === (int) $server->id
                && $lockedTarget->package_type === $currentPackage->package_type
                && $lockedTarget->billing_cycle === $targetPackage->billing_cycle
                && trim((string) $lockedTarget->provisioning_plan) === trim((string) $targetPackage->provisioning_plan)
                && abs((float) $lockedTarget->price - (float) $targetPackage->price) < 0.005
                && strtoupper((string) $lockedTarget->currency) === strtoupper((string) $targetPackage->currency)
                && (json_decode((string) ($lockedTarget->regional_prices ?? ''), true) ?: []) === (json_decode((string) ($targetPackage->regional_prices ?? ''), true) ?: [])
                && (json_decode((string) ($lockedTarget->limits ?? ''), true) ?: []) === (json_decode((string) ($targetPackage->limits ?? ''), true) ?: []),
                409, 'The selected catalog plan changed before checkout. Refresh and try again.');
            abort_if(DB::table('remitova_hosting_plan_changes')->where('service_instance_id', $instance->id)
                ->whereNotIn('status', ['applied', 'cancelled'])->exists(), 409,
                'A prior plan change is still pending, processing or needs staff review.');
            abort_if(DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
                ->whereIn('status', ['due', 'unpaid', 'partial', 'overdue'])->exists(), 422,
                'Pay existing hosting invoices before requesting an online plan upgrade.');
            $lineDescription = 'Hosting plan upgrade: '.$currentPackage->name.' to '.$targetPackage->name
                .' (prorated through '.$periodEnd->toDateString().')';
            $lines = [[
                'description' => $lineDescription, 'quantity' => 1, 'unit_price' => $tax['subtotal'],
                'amount' => $tax['subtotal'], 'currency' => $targetCurrency,
            ]];
            if ($tax['tax_total'] > 0) $lines[] = [
                'description' => 'Tax ('.number_format($tax['rate_percent'], 2).'%)', 'quantity' => 1,
                'unit_price' => $tax['tax_total'], 'amount' => $tax['tax_total'], 'currency' => $targetCurrency,
            ];
            $invoiceId = DB::table('remitova_invoices')->insertGetId([
                'number' => $invoiceNumber, 'user_id' => $instance->user_id, 'tenant_id' => $tenantId,
                'order_id' => null, 'service_instance_id' => $instance->id,
                'status' => $tax['total'] <= 0 ? 'paid' : 'due', 'issued_at' => now()->toDateString(),
                'due_at' => now()->addDays(14)->toDateString(), 'subtotal' => $tax['subtotal'],
                'tax_total' => $tax['tax_total'], 'total' => $tax['total'], 'amount_paid' => 0,
                'currency' => $targetCurrency, 'lines' => json_encode($lines),
                'immutable_hash' => hash('sha256', json_encode($lines)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $changeId = DB::table('remitova_hosting_plan_changes')->insertGetId([
                'service_instance_id' => $instance->id, 'user_id' => $instance->user_id, 'tenant_id' => $tenantId,
                'from_package_id' => $currentPackage->id, 'to_package_id' => $targetPackage->id,
                'invoice_id' => $invoiceId, 'status' => $tax['total'] <= 0 ? 'queued' : 'pending_payment',
                'amount_due' => $tax['total'], 'currency' => $targetCurrency,
                'effective_at' => now(), 'metadata' => json_encode([
                    'cycle_difference' => round($targetAmount - (float) $instance->amount, 2),
                    'period_start' => $periodStart->toDateString(), 'period_end' => $periodEnd->toDateString(),
                    'prorated_seconds' => $remainingSeconds, 'period_seconds' => $periodSeconds,
                    'target_cycle_amount' => $targetAmount, 'target_currency' => $targetCurrency,
                    'billing_cycle' => $instance->billing_cycle,
                    'provider_plan' => trim((string) $targetPackage->provisioning_plan),
                    'target_limits' => json_decode((string) ($targetPackage->limits ?? ''), true) ?: [],
                ]), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'hosting.plan_change_requested',
                    'subject_type' => 'hosting_plan_change', 'subject_id' => $changeId, 'ip_address' => $request->ip(),
                    'metadata' => json_encode(['service_instance_id' => $instance->id, 'from_package_id' => $currentPackage->id,
                        'to_package_id' => $targetPackage->id, 'invoice_id' => $invoiceId, 'amount_due' => $tax['total'], 'currency' => $targetCurrency]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $changeId;
        });

        if ($tax['total'] <= 0) \App\Jobs\ApplyHostingPlanChange::dispatch($changeId)->afterCommit();
        return redirect()->route('remitova.portal.hosting', ['tab' => 'billing'])
            ->with('success', $tax['total'] > 0
                ? 'Upgrade invoice '.$invoiceNumber.' created for '.$targetCurrency.' '.number_format($tax['total'], 2).'. The provider plan changes after full payment.'
                : 'The prorated upgrade has no remaining balance; the provider change has been queued.');
    }

    public function cancelHostingPlanChange(int $id)
    {
        $tenantId = $this->currentTenantId();
        DB::transaction(function () use ($id, $tenantId) {
            $reference = DB::table('remitova_hosting_plan_changes')->where('id', $id)
                ->where('user_id', auth()->id())->where('tenant_id', $tenantId)->first();
            abort_unless($reference, 404);
            // Lock invoice before request row, matching the billing service's payment lock order.
            $invoice = DB::table('remitova_invoices')->where('id', $reference->invoice_id)->lockForUpdate()->first();
            $change = DB::table('remitova_hosting_plan_changes')->where('id', $id)
                ->where('user_id', auth()->id())->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($change && (int) $change->invoice_id === (int) $reference->invoice_id, 404);
            abort_unless($change->status === 'pending_payment', 409,
                'Only an unpaid hosting plan change can be cancelled here. Contact support if it is already processing or paid.');
            abort_unless($invoice && (int) $invoice->user_id === (int) $change->user_id
                && (int) ($invoice->tenant_id ?? 0) === (int) ($change->tenant_id ?? 0)
                && (int) ($invoice->service_instance_id ?? 0) === (int) $change->service_instance_id
                && (float) $invoice->amount_paid <= 0.009
                && in_array($invoice->status, ['due', 'unpaid', 'draft'], true), 409,
                'This plan-change invoice has a payment or is no longer cancellable. Contact billing support.');
            DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->where('status', 'pending_payment')->update([
                'status' => 'cancelled', 'updated_at' => now(),
            ]);
            DB::table('remitova_invoices')->where('id', $invoice->id)->where('amount_paid', '<=', 0.009)->update([
                'status' => 'void', 'updated_at' => now(),
            ]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'hosting.plan_change_cancelled',
                    'subject_type' => 'hosting_plan_change', 'subject_id' => $change->id,
                    'ip_address' => request()->ip(), 'metadata' => json_encode(['invoice_id' => $invoice->id]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('remitova.portal.hosting', ['tab' => 'billing'])->with('success', 'Unpaid plan-change request and invoice cancelled. Your current hosting plan is unchanged.');
    }

    public function setDomainAutoRenew(Request $request, int $id)
    {
        $data = $request->validate(['auto_renew' => 'required|boolean']);
        $userId = (int) auth()->id();
        $tenantId = $this->currentTenantId();
        $query = DB::table('remitova_domains')->where('id', $id)->where('user_id', $userId);
        $tenantId ? $query->where('tenant_id', $tenantId) : $query->whereNull('tenant_id');
        $domain = $query->first();
        abort_unless($domain && $domain->status === 'active', 404);
        $enable = (bool) $data['auto_renew'];

        if ($enable) {
            $instance = $domain->service_instance_id ? DB::table('remitova_service_instances')->where('id', $domain->service_instance_id)->first() : null;
            $pricing = DB::table('remitova_domain_pricing')->where('is_active', true)->where('registrar_provider', 'custom_api')->get()
                ->filter(fn ($row) => str_ends_with(strtolower((string) $domain->domain), '.'.strtolower((string) $row->tld)))
                ->sortByDesc(fn ($row) => strlen((string) $row->tld))->first();
            $providerEnabled = DB::table('remitova_integrations')->where('provider', 'custom_registrar')->where('is_enabled', true)
                ->where(function ($provider) use ($tenantId) {
                    $tenantId ? $provider->where('tenant_id', $tenantId)->orWhereNull('tenant_id') : $provider->whereNull('tenant_id');
                })->exists();
            abort_unless($instance && $pricing && (float) $pricing->renewal_price > 0
                && strtoupper((string) $instance->currency) === strtoupper((string) $pricing->currency) && $providerEnabled,
                422, 'Automatic renewal requires an active custom registrar connection and a priced renewal in this domain service currency.');
        }

        DB::transaction(function () use ($id, $domain, $enable, $tenantId): void {
            $locked = DB::table('remitova_domains')->where('id', $id)->where('user_id', auth()->id())->lockForUpdate()->first();
            abort_unless($locked && (string) $locked->expires_at === (string) $domain->expires_at, 409, 'The domain changed while saving. Refresh and try again.');
            if (! $enable) {
                $runs = DB::table('remitova_domain_renewal_runs')->where('domain_id', $id)
                    ->whereDate('for_expiry', $locked->expires_at)->whereIn('status', ['invoice_created', 'queued', 'processing', 'failed'])->get();
                foreach ($runs as $run) {
                    $invoice = DB::table('remitova_invoices')->where('id', $run->invoice_id)->lockForUpdate()->first();
                    if ($invoice && ($invoice->status === 'paid' || (float) $invoice->amount_paid > 0 || $run->status === 'processing')) {
                        abort(409, 'A paid or processing renewal must be reconciled before changing the renewal preference.');
                    }
                    if ($invoice) DB::table('remitova_invoices')->where('id', $invoice->id)->update(['status' => 'void', 'updated_at' => now()]);
                    DB::table('remitova_domain_renewal_runs')->where('id', $run->id)->update([
                        'status' => 'cancelled', 'failure_message' => null, 'updated_at' => now(),
                    ]);
                }
            }
            DB::table('remitova_domains')->where('id', $id)->update(['auto_renew' => $enable, 'updated_at' => now()]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => $enable ? 'domain.auto_renew_enabled' : 'domain.auto_renew_disabled',
                    'subject_type' => 'domain', 'subject_id' => $id, 'ip_address' => request()->ip(),
                    'metadata' => json_encode(['domain' => $domain->domain]), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', $enable
            ? 'Automatic renewal is enabled. A renewal invoice will be issued before expiry; payment is still required before the registrar is charged.'
            : 'Automatic renewal is disabled. Any unpaid renewal invoice for this expiry was voided.');
    }

    public function manageDomain(Request $request, int $id, \App\Services\Remitova\CustomApiRegistrar $registrar)
    {
        $data = $request->validate([
            'action' => 'required|in:get_nameservers,save_nameservers,get_lock,toggle_lock,get_epp,get_dns,save_dns',
            'nameservers' => 'required_if:action,save_nameservers|string|max:1200', 'locked' => 'required_if:action,toggle_lock|boolean',
            'records_json' => 'required_if:action,save_dns|string|max:30000',
        ]);
        $domain = DB::table('remitova_domains')->where('id', $id)->where('user_id', auth()->id())->where('tenant_id', $this->currentTenantId())->first();
        abort_unless($domain, 404);
        abort_unless($domain->status === 'active', 422, 'Only active registered domains can be managed.');
        $pricing = DB::table('remitova_domain_pricing')->where('is_active', true)->where('registrar_provider', 'custom_api')->get()
            ->filter(fn ($row) => str_ends_with(strtolower((string) $domain->domain), '.'.strtolower((string) $row->tld)))
            ->sortByDesc(fn ($row) => strlen((string) $row->tld))->first();
        abort_unless($pricing, 422, 'This domain is not assigned to the custom registrar API. Contact support for manual management.');

        $action = $data['action'];
        $params = ['domainid' => (int) $domain->id, 'domainname' => $domain->domain, 'registrar_reference' => $domain->registrar_reference];
        $message = 'Registrar action completed.';
        $flash = null;
        try {
            if (in_array($action, ['get_nameservers', 'save_nameservers'], true)) {
                if ($action === 'get_nameservers') {
                    $result = $registrar->call('GetNameservers', $params, $domain->tenant_id ? (int) $domain->tenant_id : null);
                    $rawNameservers = (array) ($result['data']['nameservers'] ?? []);
                    $nameservers = array_values(array_slice(array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : '', $rawNameservers), fn ($value) => $value !== ''), 0, 8));
                    $flash = ['kind' => 'nameservers', 'value' => implode("\n", $nameservers)];
                    $message = $result['message'];
                } else {
                    $nameservers = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\\r\\n]+/', (string) ($data['nameservers'] ?? '')) ?: []))));
                    if (count($nameservers) < 2 || count($nameservers) > 8) throw \Illuminate\Validation\ValidationException::withMessages(['nameservers' => 'Enter between 2 and 8 nameservers.']);
                    foreach ($nameservers as $nameserver) {
                        if (strlen($nameserver) > 253 || ! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/i', $nameserver)) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['nameservers' => 'Enter valid hostnames such as ns1.example.net.']);
                        }
                    }
                    $result = $registrar->call('SaveNameservers', $params + ['nameservers' => $nameservers], $domain->tenant_id ? (int) $domain->tenant_id : null);
                    DB::table('remitova_domains')->where('id', $id)->update(['nameservers' => json_encode($nameservers), 'updated_at' => now()]);
                    $message = $result['message'];
                }
            } elseif (in_array($action, ['get_lock', 'toggle_lock'], true)) {
                if ($action === 'get_lock') {
                    $result = $registrar->call('GetRegistrarLock', $params, $domain->tenant_id ? (int) $domain->tenant_id : null);
                    $providerLock = $result['data']['locked'] ?? $result['data']['lock'] ?? null;
                    $parsedLock = $providerLock === null ? null : filter_var($providerLock, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $locked = $parsedLock ?? (bool) $domain->locked;
                } else {
                    $locked = (bool) ($data['locked'] ?? false);
                    $result = $registrar->call('SaveRegistrarLock', $params + ['locked' => $locked], $domain->tenant_id ? (int) $domain->tenant_id : null);
                    DB::table('remitova_domains')->where('id', $id)->update(['locked' => $locked, 'updated_at' => now()]);
                }
                $flash = ['kind' => 'lock', 'value' => $locked];
                $message = $result['message'];
            } elseif ($action === 'get_epp') {
                $result = $registrar->call('GetEPPCode', $params, $domain->tenant_id ? (int) $domain->tenant_id : null);
                $epp = trim((string) ($result['data']['epp_code'] ?? $result['data']['code'] ?? ''));
                abort_if($epp === '', 502, 'The registrar did not return an EPP authorization code.');
                $flash = ['kind' => 'epp', 'value' => $epp];
                $message = 'EPP authorization code retrieved. Copy it now; it is not stored in the portfolio.';
            } else {
                if ($action === 'get_dns') {
                    $result = $registrar->call('GetDNS', $params, $domain->tenant_id ? (int) $domain->tenant_id : null);
                    $records = array_slice((array) ($result['data']['records'] ?? []), 0, 500);
                    $flash = ['kind' => 'dns', 'value' => json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]'];
                    $message = $result['message'];
                } else {
                    $records = json_decode((string) ($data['records_json'] ?? '[]'), true);
                    if (! is_array($records) || ! array_is_list($records) || count($records) > 500) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['records_json' => 'Provide a JSON array of up to 500 DNS records.']);
                    }
                    $normalized = [];
                    foreach ($records as $record) {
                        if (! is_array($record)) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['records_json' => 'Each record must be a JSON object.']);
                        }
                        $ttl = filter_var($record['ttl'] ?? 3600, FILTER_VALIDATE_INT, ['options' => ['min_range' => 60, 'max_range' => 86400]]);
                        $priority = array_key_exists('priority', $record) && $record['priority'] !== null
                            ? filter_var($record['priority'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]])
                            : null;
                        if (! in_array(strtoupper((string) ($record['type'] ?? '')), ['A','AAAA','CNAME','MX','TXT','NS','SRV'], true)
                            || empty($record['name']) || ! is_string($record['name']) || strlen($record['name']) > 253
                            || ! isset($record['value']) || ! is_string($record['value']) || trim($record['value']) === '' || strlen($record['value']) > 2000
                            || $ttl === false || $priority === false) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['records_json' => 'Each record needs a supported type, name, value and TTL between 60 and 86400 seconds; priority must be 0–65535.']);
                        }
                        $normalized[] = [
                            'type' => strtoupper((string) $record['type']), 'name' => trim($record['name']),
                            'value' => trim($record['value']), 'ttl' => $ttl, 'priority' => $priority,
                        ];
                    }
                    $result = $registrar->call('SaveDNS', $params + ['records' => $normalized], $domain->tenant_id ? (int) $domain->tenant_id : null);
                    DB::transaction(function () use ($domain, $normalized) {
                        DB::table('remitova_dns_records')->where('domain_id', $domain->id)->delete();
                        if ($normalized !== []) DB::table('remitova_dns_records')->insert(array_map(fn ($record) => $record + [
                            'domain_id' => $domain->id, 'created_at' => now(), 'updated_at' => now(),
                        ], $normalized));
                    });
                    $message = $result['message'];
                }
            }
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['domain_management' => $exception->getMessage()]);
        }

        DB::table('remitova_audit_logs')->insert([
            'user_id' => auth()->id(), 'tenant_id' => $domain->tenant_id, 'action' => 'domain.'.$action,
            'subject_type' => 'domain', 'subject_id' => $domain->id, 'ip_address' => $request->ip(),
            'metadata' => json_encode(['registrar' => $domain->registrar]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', $message)->with('domain_management_'.$id, $flash);
    }

    public function purchaseSeoService(Request $request, \App\Services\Remitova\DataForSeoClient $provider)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:remitova_seo_products,id',
            'project_id' => 'required|integer|exists:remitova_seo_projects,id',
            'keyword' => 'nullable|string|min:2|max:120',
            'location' => 'nullable|string|min:2|max:80',
            'target_page' => 'nullable|url|max:2048',
            'campaign_keywords' => 'nullable|string|max:2400',
            'anchor_texts' => 'nullable|string|max:2400',
        ]);
        $tenantId = $this->currentTenantId();
        $productQuery = DB::table('remitova_seo_products')->where('id', $data['product_id'])->where('is_active', true);
        $tenantId ? $productQuery->where(function ($query) use ($tenantId) {
            $query->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
        }) : $productQuery->whereNull('tenant_id');
        $product = $productQuery->first();
        abort_unless($product, 404);
        abort_unless(in_array($product->report_type, ['google_serp', 'backlink_summary', 'manual_link_campaign'], true), 422, 'This SEO report type is not supported.');
        $indexerProvider = trim((string) ($product->indexer_provider ?? '')) ?: null;
        if ($indexerProvider && ! app(SeoIndexerManager::class)->enabled($indexerProvider, $tenantId)) {
            return back()->withErrors(['seo_purchase' => 'The included link-indexing provider is temporarily unavailable. Please contact support before ordering.']);
        }
        if ($product->report_type === 'google_serp' && trim((string) ($data['keyword'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['keyword' => 'Enter the keyword for this Google search report.']);
        }
        if ($product->report_type !== 'manual_link_campaign' && ! $provider->configuration($tenantId)) {
            return back()->withErrors(['seo_purchase' => 'SEO provider is temporarily unavailable. Please contact support before ordering.']);
        }
        if (app(\App\Services\Payments\PaymentGatewayManager::class)->activeGateways((string) $product->currency)->isEmpty()) {
            return back()->withErrors(['seo_purchase' => 'There is currently no enabled payment method for this service currency. Please contact support.']);
        }
        $projectQuery = DB::table('remitova_seo_projects')->where('id', $data['project_id'])->where('user_id', auth()->id());
        $tenantId ? $projectQuery->where('tenant_id', $tenantId) : $projectQuery->whereNull('tenant_id');
        $project = $projectQuery->first();
        abort_unless($project, 404);
        $campaignRequest = null;
        if ($product->report_type === 'manual_link_campaign') {
            $targetPage = trim((string) ($data['target_page'] ?? ''));
            $targetParts = parse_url($targetPage);
            $targetHost = strtolower(rtrim((string) ($targetParts['host'] ?? ''), '.'));
            $scheme = strtolower((string) ($targetParts['scheme'] ?? ''));
            if (! in_array($scheme, ['http', 'https'], true) || $targetHost === ''
                || ($targetHost !== strtolower($project->domain) && ! str_ends_with($targetHost, '.'.strtolower($project->domain)))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['target_page' => 'Enter an HTTP(S) page on the selected project domain.']);
            }
            $keywords = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) ($data['campaign_keywords'] ?? '')) ?: []))));
            $anchors = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) ($data['anchor_texts'] ?? '')) ?: []))));
            if ($targetPage === '' || $keywords === [] || $anchors === [] || count($keywords) > 20 || count($anchors) > 20
                || collect($keywords)->contains(fn ($value) => mb_strlen($value) > 120)
                || collect($anchors)->contains(fn ($value) => mb_strlen($value) > 160)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['campaign_keywords' => 'Provide a target page, 1–20 keywords, and 1–20 anchor texts (one per line or comma-separated).']);
            }
            $campaignRequest = ['target_page' => $targetPage, 'keywords' => $keywords, 'anchor_texts' => $anchors];
        }

        $tax = app(\App\Services\Remitova\BillingService::class)->quoteTax((float) $product->retail_price, $this->currentCountryCode());
        $invoiceNumber = 'INV-'.strtoupper(Str::random(10));
        $reportType = (string) $product->report_type;
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $location = in_array($reportType, ['backlink_summary', 'manual_link_campaign'], true) ? 'Global' : (trim((string) ($data['location'] ?? 'Kenya')) ?: 'Kenya');
        DB::transaction(function () use ($request, $tenantId, $product, $project, $tax, $invoiceNumber, $location, $keyword, $reportType, $campaignRequest, $indexerProvider) {
            $seoOrderId = DB::table('remitova_seo_orders')->insertGetId([
                'tenant_id' => $tenantId, 'user_id' => auth()->id(), 'seo_project_id' => $project->id,
                'product_id' => $product->id, 'provider' => $reportType === 'manual_link_campaign' ? 'manual_link_campaign' : 'dataforseo', 'report_type' => $reportType, 'indexer_provider' => $indexerProvider, 'status' => 'awaiting_payment',
                'keyword' => $keyword, 'location' => $location, 'campaign_request' => $campaignRequest ? json_encode($campaignRequest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null, 'currency' => strtoupper((string) $product->currency),
                'retail_price' => $product->retail_price, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $currency = strtoupper((string) $product->currency);
            $lineDescription = $reportType === 'google_serp'
                ? $product->name.' — '.$keyword.' ('.$project->domain.')'
                : $product->name.' — '.$project->domain;
            if ($indexerProvider) $lineDescription .= ' + automatic '.$indexerProvider.' URL submission';
            $lines = [[
                'description' => $lineDescription,
                'quantity' => 1, 'unit_price' => $tax['subtotal'], 'amount' => $tax['subtotal'], 'currency' => $currency,
            ]];
            if ($tax['tax_total'] > 0) $lines[] = [
                'description' => 'Tax ('.number_format($tax['rate_percent'], 2).'%)', 'quantity' => 1,
                'unit_price' => $tax['tax_total'], 'amount' => $tax['tax_total'], 'currency' => $currency,
            ];
            $invoiceId = DB::table('remitova_invoices')->insertGetId([
                'number' => $invoiceNumber, 'user_id' => auth()->id(), 'tenant_id' => $tenantId,
                'status' => 'due', 'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(14)->toDateString(),
                'subtotal' => $tax['subtotal'], 'tax_total' => $tax['tax_total'], 'total' => $tax['total'],
                'amount_paid' => 0, 'currency' => $currency, 'lines' => json_encode($lines),
                'immutable_hash' => hash('sha256', json_encode($lines)), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('remitova_seo_orders')->where('id', $seoOrderId)->update(['invoice_id' => $invoiceId, 'updated_at' => now()]);
            DB::table('remitova_audit_logs')->insert([
                'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'seo_order.created',
                'subject_type' => 'seo_order', 'subject_id' => $seoOrderId, 'ip_address' => $request->ip(),
                'metadata' => json_encode(['product_id' => $product->id, 'report_type' => $reportType, 'invoice_number' => $invoiceNumber]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return redirect('/invoices')->with('success', 'SEO report order created. Pay invoice '.$invoiceNumber.' with an enabled payment method to start provider fulfillment.');
    }

    public function checkSeoRankings(Request $request, int $id, \App\Services\Remitova\DataForSeoClient $provider)
    {
        $data = $request->validate(['keyword' => 'required|string|min:2|max:120', 'location' => 'nullable|string|max:80']);
        $tenantId = $this->currentTenantId();
        $projectQuery = DB::table('remitova_seo_projects')->where('id', $id)->where('user_id', auth()->id());
        $tenantId ? $projectQuery->where('tenant_id', $tenantId) : $projectQuery->whereNull('tenant_id');
        $project = $projectQuery->first();
        abort_unless($project, 404);
        try {
            $result = $provider->liveRankings($tenantId, $project->domain, trim($data['keyword']), trim((string) ($data['location'] ?? 'Kenya')) ?: 'Kenya');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['seo_rank' => $exception instanceof \RuntimeException ? $exception->getMessage() : 'The SEO data provider is temporarily unavailable.']);
        }
        $settings = json_decode((string) $project->settings, true) ?: [];
        $checks = array_values(array_filter($settings['rank_checks'] ?? [], 'is_array'));
        array_unshift($checks, $result);
        $settings['rank_checks'] = array_slice($checks, 0, 20);
        DB::table('remitova_seo_projects')->where('id', $project->id)->update([
            'settings' => json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
        ]);
        DB::table('remitova_audit_logs')->insert([
            'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'seo_project.rank_checked',
            'subject_type' => 'seo_project', 'subject_id' => $project->id, 'ip_address' => $request->ip(),
            'metadata' => json_encode(['provider' => 'dataforseo', 'keyword' => $result['keyword'], 'position' => $result['position']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Live ranking check completed by DataForSEO.');
    }

    public function createSeoProject(Request $request)
    {
        $data = $request->validate([
            'domain' => 'required|string|max:253|regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            'label' => 'nullable|string|max:160',
        ]);
        $domain = strtolower(trim($data['domain']));
        $existingQuery = DB::table('remitova_seo_projects')->where('user_id', auth()->id())->where('domain', $domain);
        $tenantId = $this->currentTenantId();
        $tenantId ? $existingQuery->where('tenant_id', $tenantId) : $existingQuery->whereNull('tenant_id');
        $existing = $existingQuery->exists();
        if ($existing) return back()->with('info', 'That website is already in your SEO workspace.');
        $id = DB::table('remitova_seo_projects')->insertGetId([
            'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'domain' => $domain, 'label' => trim((string) ($data['label'] ?? '')) ?: null,
            'settings' => json_encode(['country_code' => $this->currentCountryCode()]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_audit_logs')->insert([
            'user_id' => auth()->id(), 'tenant_id' => $this->currentTenantId(), 'action' => 'seo_project.created',
            'subject_type' => 'seo_project', 'subject_id' => $id, 'ip_address' => $request->ip(),
            'metadata' => json_encode(['domain' => $domain]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect('/seo')->with('success', 'Website added to your SEO workspace. Connect a verified analytics or SEO data provider to populate rankings and backlink reports.');
    }

    public function applyInvoiceCredit(int $id, \App\Services\Remitova\BillingService $billing)
    {
        $invoice = $billing->applyAccountCredit((int) auth()->id(), $id);

        return back()->with('success', 'Account credit applied to invoice '.$invoice->number.'.');
    }

    /** Stream a purchased digital product through an HMAC-signed, owner-scoped link. */
    public function downloadEntitlementFile(Request $request, int $entitlement, string $token)
    {
        $user = $request->user();
        abort_unless($user, 401);
        $row = DB::table('remitova_entitlements')->where('id', $entitlement)->where('user_id', $user->id)->first();
        abort_unless($row && $row->file_path && ! $row->revoked_at, 403, 'This download link is invalid or has been revoked.');
        abort_unless(\App\Services\Orders\EntitlementService::verifyDownloadToken($row, $token), 403, 'This download link is invalid or has expired.');
        if ($row->expires_at !== null && \Illuminate\Support\Carbon::parse($row->expires_at)->isPast()) {
            abort(410, 'This download has expired.');
        }

        $relative = ltrim((string) $row->file_path, '/');
        $candidates = array_filter([
            storage_path('app/'.preg_replace('#^storage/#', '', $relative)),
            public_path($relative),
            storage_path('app/public/'.preg_replace('#^storage/#', '', $relative)),
        ]);
        $absolute = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $absolute = $candidate;
                break;
            }
        }
        abort_unless($absolute !== null, 404, 'The purchased file is not available right now. Contact support if this persists.');

        if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
            DB::table('remitova_audit_logs')->insert([
                'user_id' => $user->id, 'tenant_id' => $row->tenant_id, 'action' => 'entitlement.downloaded',
                'subject_type' => 'entitlement', 'subject_id' => (int) $row->id, 'ip_address' => $request->ip(),
                'metadata' => json_encode(['order_id' => $row->order_id, 'file' => basename($absolute)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return response()->download($absolute, basename($absolute), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadInvoicePdf(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user, 401);
        $query = DB::table('remitova_invoices')
            ->join('users as invoice_owner', 'invoice_owner.id', '=', 'remitova_invoices.user_id')
            ->where('remitova_invoices.id', $id)
            ->select('remitova_invoices.*', 'invoice_owner.name as client_name', 'invoice_owner.email as client_email');
        if (! $user->isAdmin()) {
            $query->where('remitova_invoices.user_id', $user->id);
            if ($user->tenant_id) $query->where('remitova_invoices.tenant_id', $user->tenant_id);
            else $query->whereNull('remitova_invoices.tenant_id');
        } elseif (! $user->is_global_super_admin) {
            if ($user->tenant_id) {
                $query->where('remitova_invoices.tenant_id', $user->tenant_id)
                    ->where('invoice_owner.tenant_id', $user->tenant_id);
            } else {
                $query->where('remitova_invoices.user_id', $user->id)
                    ->whereNull('remitova_invoices.tenant_id');
            }
        }
        $invoice = $query->first();
        abort_unless($invoice, 404);
        $invoice->lines = json_decode((string) $invoice->lines, true) ?: [];
        $tenantName = $invoice->tenant_id
            ? DB::table('tenants')->where('id', $invoice->tenant_id)->value('name')
            : null;
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $invoice->number) ?: 'invoice-'.$id;

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('remitova.invoices.pdf', [
            'invoice' => $invoice, 'issuerName' => $tenantName ?: 'Remitova',
        ])->setPaper('a4')->download($filename.'.pdf');
    }

    public function payInvoice(Request $request, int $id, PaymentGatewayManager $gatewayManager, \App\Services\Remitova\BillingService $billing)
    {
        $invoice=DB::table('remitova_invoices')->where('id',$id)->where('user_id',auth()->id())->first();
        abort_unless($invoice,404);
        $billing->assertInvoiceIntegrityForPayment($invoice);
        $balance=round((float)$invoice->total-(float)$invoice->amount_paid,2);
        if($balance<=0||$invoice->status==='void') return back()->with('info','This invoice has no outstanding balance.');
        $allowed=$gatewayManager->allowedCheckoutSlugs((string)$invoice->currency);
        if($allowed===[]) return back()->with('error','No payment provider is currently enabled for this currency. Contact support for payment options.');
        $data=$request->validate(['gateway'=>['required','string','max:60',\Illuminate\Validation\Rule::in($allowed)]]);
        $user=auth()->user();
        $result=$gatewayManager->initiate(
            gatewaySlug:$data['gateway'],amount:$balance,currency:(string)$invoice->currency,purpose:'remitova_invoice',
            metadata:[
                'remitova_invoice_id'=>(int)$invoice->id,'invoice_number'=>(string)$invoice->number,
                'description'=>'Remitova invoice '.$invoice->number,'email'=>$user->email,'name'=>$user->name,
                'return_url'=>url('/invoices'),
            ],
            userId:$user->id,idempotencyKey:'remitova-invoice-'.$invoice->id.'-'.$user->id.'-'.Str::random(12)
        );
        $transaction=$result['transaction'];
        if(empty($result['result']['success'])) return back()->with('error',$result['result']['message']??'Payment could not be started.');
        if($gatewayManager->supportsEmbeddedCheckout($transaction)) return redirect()->route('checkout.pay',$transaction->reference);
        if(!empty($result['result']['redirect_url'])) return redirect()->away((string)$result['result']['redirect_url']);
        return redirect()->route('checkout.status',$transaction->reference)->with('info','Complete the payment and return here to see the verified invoice status.');
    }

    public function submitBrief(Request $request)
    {
        $data=$request->validate([
            'project_type'=>'required|string|max:120','title'=>'nullable|string|max:180',
            'business_type'=>'nullable|string|max:120','goals'=>'nullable|array','goals.*'=>'string|max:120',
            'pages'=>'nullable|array','pages.*'=>'string|max:120','features'=>'nullable|array','features.*'=>'string|max:120',
            'integrations'=>'nullable|array','integrations.*'=>'string|max:120','timeline'=>'nullable|string|max:80',
            'budget'=>'nullable|string|max:80','references'=>'nullable|string|max:3000','package_slug'=>'nullable|string|max:100',
            'email'=>'required|email|max:255','phone'=>'nullable|string|max:40','requirements'=>'required|string|max:10000',
            'attachments'=>'nullable|array|max:5','attachments.*'=>'file|max:10240|mimes:pdf,doc,docx,png,jpg,jpeg,webp,txt',
        ]);
        $selectedPackage = null;
        if (! empty($data['package_slug'])) {
            $selectedPackage = ServicePackage::query()->where('slug', $data['package_slug'])->where('is_active', true)
                ->whereIn('package_type', ['website', 'ecommerce', 'software', 'mobile-app'])->first();
            if (! $selectedPackage) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'package_slug' => 'That project package is no longer available. Please choose another option or continue without one.',
                ]);
            }
            $this->applyRegionalPrices(collect([$selectedPackage]));
        }
        $client=auth()->check()&&hash_equals(strtolower((string)auth()->user()->email),strtolower((string)$data['email']))?auth()->user():null;
        $files=[];
        foreach($request->file('attachments',[]) as $file){
            $path=$file->store('remitova/project-briefs/'.Str::uuid(),'local');
            $files[]=['path'=>$path,'name'=>Str::limit($file->getClientOriginalName(),180,''),'mime'=>$file->getMimeType(),'size'=>$file->getSize()];
        }
        $brief=$data;
        unset($brief['attachments'], $brief['package_slug']);
        $brief['attachments']=$files;
        $brief['selected_package']=$selectedPackage ? [
            'id'=>(int)$selectedPackage->id,'slug'=>$selectedPackage->slug,'name'=>$selectedPackage->name,
            'package_type'=>$selectedPackage->package_type,'description'=>$selectedPackage->description,
            'price'=>(float)$selectedPackage->price,'currency'=>strtoupper((string)$selectedPackage->currency),
            'billing_cycle'=>$selectedPackage->billing_cycle,'features'=>$selectedPackage->features?:[],
        ] : null;
        $briefId=DB::table('remitova_project_briefs')->insertGetId([
            'user_id'=>$client?->id,'tenant_id'=>$this->currentTenantId(),'project_type'=>$data['project_type'],
            'title'=>$data['title']??null,'brief'=>json_encode($brief,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
            'status'=>'submitted','currency'=>$this->currentCurrency(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        app(\App\Services\NotificationTriggerService::class)->fire('project_brief_received',$client,[
            'project_type'=>$data['project_type'],'project_title'=>$data['title']??'Digital project',
            'reference'=>'PRJ-'.$briefId,'url'=>url('/projects'),'action_label'=>'View project brief',
        ],$data['email'],$data['phone']??null);
        return redirect('/projects')->with('success','Your project brief and attachments are in our review queue. A Remitova specialist will follow up.');
    }

    public function downloadBriefFile(int $id, int $index)
    {
        $brief=DB::table('remitova_project_briefs')->where('id',$id)->first();
        abort_unless($brief,404);
        abort_unless((auth()->check() && (auth()->id()==$brief->user_id || auth()->user()->isAdmin())),403);
        $payload=json_decode((string)$brief->brief,true)?:[];
        $file=$payload['attachments'][$index]??null;
        abort_unless(is_array($file)&&isset($file['path'])&&Storage::disk('local')->exists($file['path']),404);
        return Storage::disk('local')->download($file['path'],$file['name']??basename($file['path']));
    }

    public function submitProjectMilestoneFeedback(Request $request, int $milestoneId)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,changes_requested',
            'revision' => 'required|integer|min:1|max:4294967295',
            'note' => 'nullable|string|max:2000|required_if:decision,changes_requested',
            'idempotency_key' => 'required|uuid',
        ]);
        $user = $request->user();
        $tenantId = $this->currentTenantId();
        $payloadHash = hash('sha256', json_encode([
            'decision' => $data['decision'], 'revision' => (int) $data['revision'],
            'note' => trim((string) ($data['note'] ?? '')),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        try {
            $result = DB::transaction(function () use ($request, $data, $milestoneId, $user, $tenantId, $payloadHash) {
            $milestone = DB::table('remitova_project_milestones')->where('id', $milestoneId)
                ->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($milestone, 404);
            $briefQuery = DB::table('remitova_project_briefs')->where('id', $milestone->project_brief_id)
                ->where('user_id', $user->id);
            $tenantId ? $briefQuery->where('tenant_id', $tenantId) : $briefQuery->whereNull('tenant_id');
            $brief = $briefQuery->lockForUpdate()->first();
            abort_unless($brief, 404);

            $existing = DB::table('remitova_project_milestone_feedback')->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ((int) $existing->project_brief_id !== (int) $brief->id
                    || (int) $existing->milestone_id !== $milestoneId
                    || (int) $existing->user_id !== (int) $user->id
                    || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'idempotency_key' => 'This request key was already used for different milestone feedback.',
                    ]);
                }
                return ['duplicate' => true];
            }
            if (! ($brief->status === 'accepted' || ($brief->status === 'completed' && $brief->delivery_status === 'completed'))
                || $brief->delivery_status === 'cancelled') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'Milestone review is available only for an accepted, non-cancelled project.',
                ]);
            }
            if ($milestone->status !== 'completed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'You can review a milestone after the delivery team marks it completed.',
                ]);
            }

            $latestRevision = (int) DB::table('remitova_project_milestone_versions')
                ->where('milestone_id', $milestoneId)->max('revision');
            if ($latestRevision === 0) {
                $now = now();
                DB::table('remitova_project_milestone_versions')->insert([
                    'tenant_id' => $tenantId, 'project_brief_id' => (int) $brief->id, 'milestone_id' => $milestoneId,
                    'revision' => 1, 'title' => $milestone->title, 'description' => $milestone->description,
                    'status' => $milestone->status, 'due_at' => $milestone->due_at,
                    'changed_by' => $milestone->created_by, 'created_at' => $milestone->created_at ?: $now,
                ]);
                $latestRevision = 1;
            }
            if ((int) $data['revision'] !== $latestRevision) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'revision' => 'This milestone changed since the page was loaded. Refresh it before submitting feedback.',
                ]);
            }
            if (DB::table('remitova_project_milestone_feedback')->where('milestone_id', $milestoneId)
                ->where('milestone_revision', $latestRevision)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'Feedback for this milestone version has already been recorded.',
                ]);
            }

            $now = now();
            $note = trim((string) ($data['note'] ?? ''));
            DB::table('remitova_project_milestone_feedback')->insert([
                'tenant_id' => $tenantId, 'project_brief_id' => (int) $brief->id,
                'milestone_id' => $milestoneId, 'user_id' => (int) $user->id,
                'milestone_revision' => $latestRevision, 'decision' => $data['decision'],
                'note' => $note !== '' ? $note : null, 'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash, 'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if (Schema::hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => $user->id, 'tenant_id' => $tenantId,
                    'action' => 'project_milestone.customer_feedback_submitted',
                    'subject_type' => 'project_milestone', 'subject_id' => $milestoneId,
                    'ip_address' => $request->ip(),
                    'metadata' => json_encode(['decision' => $data['decision'], 'revision' => $latestRevision]),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            if ($tenantId) {
                foreach (DB::table('users')->where('tenant_id', $tenantId)->where('role', 'admin')->pluck('id') as $adminId) {
                    \App\Models\UserNotification::sendTo((int) $adminId, 'projects', 'Milestone feedback received',
                        'The customer '.($data['decision'] === 'approved' ? 'approved' : 'requested changes to').' milestone “'.$milestone->title.'” on project PRJ-'.$brief->id.'.',
                        route('admin.remitova.operations'), '📋', 'info');
                }
            }
                return ['duplicate' => false];
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $existing = DB::table('remitova_project_milestone_feedback')
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if (! $existing) {
                $priorFeedback = DB::table('remitova_project_milestone_feedback')
                    ->where('milestone_id', $milestoneId)
                    ->where('milestone_revision', (int) $data['revision'])->exists();
                if ($priorFeedback) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'decision' => 'Feedback for this milestone version has already been recorded.',
                    ]);
                }
                throw $exception;
            }
            if ((int) $existing->milestone_id !== $milestoneId
                || (int) $existing->user_id !== (int) $user->id
                || (int) ($existing->tenant_id ?? 0) !== (int) ($tenantId ?? 0)
                || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'idempotency_key' => 'This request key was already used for different milestone feedback.',
                ]);
            }
            $result = ['duplicate' => true];
        }

        return $result['duplicate']
            ? back()->with('info', 'Your milestone feedback was already recorded.')
            : back()->with('success', $data['decision'] === 'approved'
                ? 'Milestone approval recorded for this version.'
                : 'Your requested changes were sent to the project team.');
    }

    public function downloadProjectMilestoneFile(Request $request, int $milestoneId, int $fileId)
    {
        $user = $request->user();
        abort_unless($user, 401);
        $query = DB::table('remitova_project_milestone_files as milestone_files')
            ->join('remitova_project_milestones as milestones', 'milestones.id', '=', 'milestone_files.milestone_id')
            ->join('remitova_project_briefs as briefs', 'briefs.id', '=', 'milestone_files.project_brief_id')
            ->whereColumn('milestones.project_brief_id', 'briefs.id')
            ->where('milestone_files.id', $fileId)
            ->whereNull('milestone_files.deleted_at')
            ->whereNull('milestone_files.storage_deleted_at')
            ->where('milestone_files.scan_status', 'clean')
            ->where('milestone_files.milestone_id', $milestoneId)
            ->select('milestone_files.storage_path', 'milestone_files.original_name', 'milestone_files.mime_type');
        $tenantId = $this->currentTenantId();
        if (! $user->isAdmin()) {
            $query->where('briefs.user_id', $user->id);
            $tenantId ? $query->where('briefs.tenant_id', $tenantId)->where('milestones.tenant_id', $tenantId)->where('milestone_files.tenant_id', $tenantId)
                : $query->whereNull('briefs.tenant_id')->whereNull('milestones.tenant_id')->whereNull('milestone_files.tenant_id');
        } elseif (! $user->is_global_super_admin) {
            $tenantId ? $query->where('briefs.tenant_id', $tenantId)->where('milestones.tenant_id', $tenantId)->where('milestone_files.tenant_id', $tenantId)
                : $query->whereNull('briefs.tenant_id')->whereNull('milestones.tenant_id')->whereNull('milestone_files.tenant_id');
        }
        $file = $query->first();
        $storagePath = (string) ($file->storage_path ?? '');
        $expectedDirectory = 'remitova/project-milestones/'.$milestoneId;
        $safePath = dirname($storagePath) === $expectedDirectory
            && ! in_array(basename($storagePath), ['', '.', '..'], true)
            && ! str_contains($storagePath, '\\');
        abort_unless($file && $safePath && Storage::disk('local')->exists($storagePath), 404);
        $downloadName = basename(str_replace('\\', '/', (string) $file->original_name)) ?: 'project-file';
        $contentType = $file->mime_type ?: 'application/octet-stream';

        return Storage::disk('local')->download($file->storage_path, $downloadName, [
            'Content-Type' => $contentType, 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function submitTicket(Request $request)
    {
        $data=$request->validate(['email'=>'required|email|max:255','subject'=>'required|string|max:180','message'=>'required|string|max:10000','department'=>'nullable|string|max:80','priority'=>'nullable|in:normal,high,urgent']);
        $number='TKT-'.strtoupper(Str::random(9));
        DB::table('remitova_tickets')->insert(['number'=>$number,'user_id'=>auth()->id(),'tenant_id'=>$this->currentTenantId(),'email'=>$data['email'],'department'=>$data['department']??'support','subject'=>$data['subject'],'priority'=>$data['priority']??'normal','status'=>'open','messages'=>json_encode([['author'=>auth()->user()?->name??'Guest','role'=>'customer','body'=>$data['message'],'created_at'=>now()->toIso8601String()]]),'created_at'=>now(),'updated_at'=>now()]);
        app(\App\Services\NotificationTriggerService::class)->fire('support_ticket_received',auth()->user(),[
            'ticket_number'=>$number,'category'=>$data['department']??'general','subject'=>$data['subject'],'url'=>url('/support'),'action_label'=>'View support request',
        ],$data['email']);
        return redirect('/support')->with('success','Your request has been logged as '.$number.'.');
    }

    public function replyToTicket(Request $request, int $id)
    {
        $data = $request->validate([
            'message' => 'required|string|min:1|max:5000',
            'idempotency_key' => 'required|uuid',
        ]);
        $tenantId = $this->currentTenantId();
        $user = auth()->user();

        $added = DB::transaction(function () use ($id, $data, $tenantId, $user, $request) {
            $ticket = DB::table('remitova_tickets')->where('id', $id)->where('user_id', $user->id)
                ->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($ticket, 404);
            if ($ticket->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ticket' => 'This ticket is closed. Open a new request if you still need help.',
                ]);
            }

            $messages = json_decode((string) $ticket->messages, true);
            if (! is_array($messages)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ticket' => 'The existing conversation could not be read. Contact support to avoid losing history.',
                ]);
            }
            foreach ($messages as $message) {
                if (is_array($message) && hash_equals((string) ($message['request_id'] ?? ''), $data['idempotency_key'])) {
                    return false;
                }
            }
            $messages[] = [
                'request_id' => $data['idempotency_key'],
                'author' => $user->name,
                'role' => 'customer',
                'body' => trim($data['message']),
                'created_at' => now()->toIso8601String(),
            ];
            DB::table('remitova_tickets')->where('id', $id)->update([
                'messages' => json_encode($messages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => 'customer_reply',
                'last_reply_at' => now(),
                'updated_at' => now(),
            ]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => $user->id, 'tenant_id' => $tenantId, 'action' => 'ticket.customer_replied',
                    'subject_type' => 'ticket', 'subject_id' => $id, 'ip_address' => $request->ip(),
                    'metadata' => json_encode(['ticket_number' => $ticket->number]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            foreach (DB::table('users')->where('tenant_id', $tenantId)->where('role', 'admin')->pluck('id') as $adminId) {
                \App\Models\UserNotification::sendTo(
                    (int) $adminId,
                    'support',
                    'Customer replied to a ticket',
                    'Ticket '.$ticket->number.' received a new customer response.',
                    route('admin.remitova.operations'),
                    '💬',
                    'info',
                );
            }
            return true;
        });

        return back()->with('success', $added
            ? 'Your reply was added to the support conversation.'
            : 'This reply was already recorded in the support conversation.');
    }

    private function hostingUpgradeOptions(object $instance, $packages, string $countryCode)
    {
        if ($instance->status !== 'active' || ! in_array($instance->server_module, ['cpanel', 'custom_api'], true)
            || ! $instance->server_id || ! $instance->instance_package_type) return collect();

        return $packages->filter(function ($candidate) use ($instance, $countryCode) {
            if ((int) $candidate->hosting_server_id !== (int) $instance->server_id
                || $candidate->package_type !== $instance->instance_package_type
                || $candidate->billing_cycle !== $instance->billing_cycle
                || trim((string) $candidate->provisioning_plan) === '') return false;
            if ($instance->server_module === 'cpanel' && $candidate->package_type !== 'hosting') return false;

            $amount = (float) $candidate->getRawOriginal('price');
            $currency = strtoupper((string) ($candidate->getRawOriginal('currency') ?: 'USD'));
            $regionalPrices = $candidate->getRawOriginal('regional_prices');
            $regionalPrices = is_array($regionalPrices) ? $regionalPrices : (json_decode((string) $regionalPrices, true) ?: []);
            $regionalPrice = $regionalPrices[$countryCode] ?? $regionalPrices['GLOBAL'] ?? null;
            if (is_array($regionalPrice) && isset($regionalPrice['price'], $regionalPrice['currency'])) {
                $amount = (float) $regionalPrice['price'];
                $currency = strtoupper((string) $regionalPrice['currency']);
            }
            $converted = Currency::convert($amount, $currency, strtoupper((string) $instance->currency));
            if (strtoupper((string) $converted['currency']) !== strtoupper((string) $instance->currency)) return false;

            return (float) $converted['amount'] > (float) $instance->amount;
        })->values();
    }

    private function applyRegionalPrices($items): void
    {
        if ($items instanceof Service || $items instanceof ServicePackage) {
            $this->applyRegionalPrice($items);
            return;
        }

        foreach ($items as $item) {
            $this->applyRegionalPrice($item);
        }
    }

    private function applyRegionalPrice($item): void
    {
        $priceColumn = $item instanceof Service ? 'starting_price' : 'price';
        $amount = (float) $item->{$priceColumn};
        $sourceCurrency = strtoupper((string) ($item->currency ?: 'USD'));
        $regionalPrices = $item->regional_prices ?? [];
        if (is_string($regionalPrices)) {
            $regionalPrices = json_decode($regionalPrices, true) ?: [];
        }
        if (is_array($regionalPrices)) {
            $override = $regionalPrices[$this->currentCountryCode()] ?? $regionalPrices['GLOBAL'] ?? null;
            if (is_array($override) && isset($override['price'], $override['currency'])) {
                $amount = (float) $override['price'];
                $sourceCurrency = strtoupper((string) $override['currency']);
            }
        }

        $converted = Currency::convert($amount, $sourceCurrency, $this->currentCurrency());
        $item->setAttribute($priceColumn, (float) $converted['amount']);
        $item->setAttribute('currency', strtoupper((string) $converted['currency']));
    }

    public function respondToProjectQuote(Request $request, int $id)
    {
        $data = $request->validate([
            'decision' => 'required|in:accepted,rejected',
            'idempotency_key' => 'required|uuid',
            'customer_note' => 'nullable|string|max:2000',
        ]);
        $user = auth()->user();
        $tenantId = $this->currentTenantId();
        $result = DB::transaction(function () use ($id, $data, $user, $tenantId, $request) {
            $brief = DB::table('remitova_project_briefs')->where('id', $id)->where('user_id', $user->id)
                ->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($brief, 404);
            $existing = DB::table('remitova_project_quote_decisions')->where('project_brief_id', $id)->first();
            if ($existing) {
                if ((int) $existing->user_id === (int) $user->id
                    && hash_equals((string) $existing->idempotency_key, $data['idempotency_key'])
                    && $existing->decision === $data['decision']) {
                    return ['duplicate' => true, 'decision' => $existing->decision];
                }
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'A response has already been recorded for this proposal. Contact support if the scope needs to change.',
                ]);
            }
            if (DB::table('remitova_project_quote_decisions')->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'idempotency_key' => 'This request key was already used. Refresh the page and submit the response again.',
                ]);
            }
            if ($brief->status !== 'quoted' || ! is_numeric($brief->estimated_budget) || (float) $brief->estimated_budget <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'This proposal is not ready for a response. Contact the project team for clarification.',
                ]);
            }
            $proposal = DB::table('remitova_project_proposals')->where('project_brief_id', $id)->orderByDesc('version')->first();
            if ($proposal && \Illuminate\Support\Carbon::parse($proposal->valid_until)->startOfDay()->lt(now()->startOfDay())) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'This proposal has expired. Contact the project team for an updated proposal.',
                ]);
            }
            if ($proposal && (round((float) $proposal->total, 2) !== round((float) $brief->estimated_budget, 2)
                || strtoupper((string) $proposal->currency) !== strtoupper((string) $brief->currency))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'decision' => 'The proposal snapshot needs staff review before a response can be recorded.',
                ]);
            }
            $proposalSnapshot = $proposal ? [
                'version' => (int) $proposal->version,
                'summary' => $proposal->summary,
                'line_items' => json_decode((string) $proposal->line_items, true) ?: [],
                'assumptions' => json_decode((string) $proposal->assumptions, true) ?: [],
                'exclusions' => json_decode((string) $proposal->exclusions, true) ?: [],
                'total' => (float) $proposal->total,
                'currency' => strtoupper((string) $proposal->currency),
                'valid_until' => $proposal->valid_until,
            ] : null;

            $decidedAt = now();
            DB::table('remitova_project_quote_decisions')->insert([
                'tenant_id' => $tenantId, 'project_brief_id' => $id,
                'proposal_id' => $proposal?->id, 'proposal_version' => $proposal?->version,
                'user_id' => $user->id,
                'decision' => $data['decision'], 'quoted_amount' => round((float) $brief->estimated_budget, 2),
                'currency' => strtoupper((string) $brief->currency), 'project_title' => $brief->title ?: $brief->project_type,
                'proposal_snapshot' => $proposalSnapshot ? json_encode($proposalSnapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
                'customer_note' => isset($data['customer_note']) ? trim($data['customer_note']) : null,
                'idempotency_key' => $data['idempotency_key'], 'decided_at' => $decidedAt,
                'created_at' => $decidedAt, 'updated_at' => $decidedAt,
            ]);
            DB::table('remitova_project_briefs')->where('id', $id)->update([
                'status' => $data['decision'], 'reviewed_at' => $decidedAt, 'updated_at' => $decidedAt,
            ]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => $user->id, 'tenant_id' => $tenantId, 'action' => 'project_quote.customer_responded',
                    'subject_type' => 'project_brief', 'subject_id' => $id, 'ip_address' => $request->ip(),
                    'metadata' => json_encode(['decision' => $data['decision'], 'amount' => (float) $brief->estimated_budget, 'currency' => $brief->currency, 'proposal_version' => $proposal?->version]),
                    'created_at' => $decidedAt, 'updated_at' => $decidedAt,
                ]);
            }
            if ($tenantId) {
                foreach (DB::table('users')->where('tenant_id', $tenantId)->where('role', 'admin')->pluck('id') as $adminId) {
                    \App\Models\UserNotification::sendTo((int) $adminId, 'projects',
                        $data['decision'] === 'accepted' ? 'Project proposal accepted' : 'Project proposal declined',
                        'A customer responded to proposal PRJ-'.$id.'.', route('admin.remitova.operations'), '📋', 'info');
                }
            }

            return ['duplicate' => false, 'decision' => $data['decision']];
        });

        if ($result['duplicate']) {
            return back()->with('info', 'Your response was already recorded.');
        }
        return back()->with('success', $result['decision'] === 'accepted'
            ? 'Proposal acceptance recorded. The project team will confirm scope and next steps; no invoice or service order was created.'
            : 'Proposal decline recorded. Contact the project team if you would like to discuss a different scope.');
    }

    private function currentTenantId(): ?int { $id=function_exists('current_tenant_id')?current_tenant_id():Tenant::query()->where('is_primary',true)->value('id'); return $id?(int)$id:null; }
    private function currentCountryCode(): string
    {
        $tenant = function_exists('tenant') ? tenant() : Tenant::query()->where('is_primary', true)->first();
        try {
            if (function_exists('request') && str_ends_with(strtolower((string) request()->getHost()), '.co.ke')) {
                return 'KE';
            }
        } catch (\Throwable) {
        }
        if (function_exists('tenant_geo_country_code')) {
            $geoCode = tenant_geo_country_code();
            if ($geoCode) {
                return strtoupper($geoCode);
            }
        }

        return strtoupper((string) ($tenant?->country_code ?? 'US'));
    }
    private function currentCurrency(): string { return function_exists('tenant_currency') ? strtoupper(tenant_currency()) : 'USD'; }


    private function sharedData(): array
    {
        $tenant=function_exists('tenant')?tenant():Tenant::query()->where('is_primary',true)->first();
        $currency=$this->currentCurrency();
        return [
            'tenant'=>$tenant,'currency'=>$currency,'serviceCount'=>(int)DB::table('services')->count(),
            'navigation'=>[
                'Workspace'=>[['label'=>'Overview','url'=>'/','icon'=>'LayoutDashboard'],['label'=>'Services','url'=>'/services','icon'=>'Layers'],['label'=>'Projects','url'=>'/projects','icon'=>'FolderKanban']],
                'Manage'=>[['label'=>'Hosting','url'=>'/hosting','icon'=>'Server'],['label'=>'ISP billing','url'=>'/portal/isp','icon'=>'Wifi'],['label'=>'Domains','url'=>'/domains','icon'=>'Globe2'],['label'=>'Orders','url'=>'/orders','icon'=>'ShoppingBag'],['label'=>'Downloads','url'=>'/portal/downloads','icon'=>'Download'],['label'=>'Billing','url'=>'/billing','icon'=>'Wallet'],['label'=>'Support','url'=>'/support','icon'=>'LifeBuoy']],
                'Grow'=>[['label'=>'SEO intelligence','url'=>'/seo','icon'=>'ChartNoAxesCombined'],['label'=>'Social growth','url'=>'/smm','icon'=>'Share2'],['label'=>'Uptime monitoring','url'=>'/monitoring','icon'=>'MonitorCheck'],['label'=>'AI workspace','url'=>'/ai','icon'=>'Sparkles']],
                'Platform'=>[['label'=>'Integrations','url'=>'/integrations','icon'=>'Blocks'],['label'=>'Admin operations','url'=>'/admin/remitova','icon'=>'ShieldCheck']],
            ],
            'stats'=>[
                ['label'=>'Published services','value'=>number_format(DB::table('services')->where('is_published',true)->count()),'delta'=>'Catalog','icon'=>'Layers','tone'=>'mint'],
                ['label'=>'Open invoices','value'=>number_format(DB::table('remitova_invoices')->whereIn('status',['due','overdue','sent'])->count()),'delta'=>'Billing','icon'=>'ReceiptText','tone'=>'amber'],
                ['label'=>'Open requests','value'=>number_format(DB::table('remitova_tickets')->whereIn('status',['open','in_progress'])->count()),'delta'=>'Support','icon'=>'LifeBuoy','tone'=>'violet'],
                ['label'=>'Tenant regions','value'=>number_format(DB::table('tenants')->where('status','active')->count()),'delta'=>'Regional workspace','icon'=>'Globe2','tone'=>'blue'],
            ],
            'quickLinks'=>[['label'=>'Create a project brief','url'=>'/projects','icon'=>'Plus'],['label'=>'Explore services','url'=>'/services','icon'=>'ArrowUpRight'],['label'=>'Open support request','url'=>'/support','icon'=>'MessageCircle']],
            'activities'=>[
                ['icon'=>'Check','tone'=>'mint','title'=>'Your digital workspace is connected','body'=>'Services, infrastructure and support meet in one place.','time'=>'Ready'],
                ['icon'=>'CreditCard','tone'=>'blue','title'=>'Billing is built for clarity','body'=>'Review invoices, payment activity and account history.','time'=>'Workspace'],
                ['icon'=>'ShieldCheck','tone'=>'violet','title'=>'Security is part of the platform','body'=>'Use role-based access, audit history and encrypted integration secrets.','time'=>'Platform'],
            ],
        ];
    }
}
