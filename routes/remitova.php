<?php

use App\Http\Controllers\Admin\IspAdminBridgeController;
use App\Http\Controllers\Admin\RemitovaCatalogController;
use App\Http\Controllers\Admin\RemitovaKnowledgeController;
use App\Http\Controllers\RemitovaKnowledgeBaseController;
use App\Http\Controllers\IspPurchaseController;
use App\Http\Controllers\IspAccessController;
use App\Http\Controllers\Admin\RemitovaOperationsController;
use App\Http\Controllers\Admin\SeoResaleController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\RemitovaAccountController;
use App\Http\Controllers\SeoFreeToolsController;
use Illuminate\Support\Facades\Route;

Route::get('/portal',[PortalController::class,'clientDashboard'])->middleware('auth')->name('remitova.dashboard');
foreach(['services','packages','hosting','isp','domains','billing','invoices','quotes','orders','downloads','support','announcements','seo','smm','monitoring','ai','integrations','developers','projects'] as $portalSection){
    Route::get('/portal/'.$portalSection,[PortalController::class,'show'])->defaults('section',$portalSection)->middleware('auth')->name('remitova.portal.'.$portalSection);
}
Route::redirect('/portal/knowledgebase', '/knowledgebase')->name('remitova.portal.knowledgebase');
Route::redirect('/isp','/portal/isp',302)->name('remitova.isp.public');
Route::get('/seo/tools/free',[SeoFreeToolsController::class,'index'])->name('remitova.seo-tools');
Route::post('/seo/tools/free',[SeoFreeToolsController::class,'run'])->middleware('throttle:20,1')->name('remitova.seo-tools.run');
Route::post('/projects/brief',[PortalController::class,'submitBrief'])->middleware('throttle:8,1')->name('remitova.project-brief');
Route::post('/projects/briefs/{id}/decision',[PortalController::class,'respondToProjectQuote'])->whereNumber('id')->middleware(['auth','throttle:6,1'])->name('remitova.project-quote.decision');
Route::post('/orders',[PortalController::class,'submitOrder'])->middleware(['auth','throttle:8,1'])->name('remitova.order-create');
Route::post('/invoices/{id}/pay',[PortalController::class,'payInvoice'])->whereNumber('id')->middleware(['auth','throttle:6,1'])->name('remitova.invoice-pay');
Route::get('/portal/invoices/{id}/pdf',[PortalController::class,'downloadInvoicePdf'])->whereNumber('id')->middleware(['auth','throttle:10,1'])->name('remitova.invoice-pdf');
Route::get('/portal/downloads/{entitlement}/file/{token}',[PortalController::class,'downloadEntitlementFile'])->whereNumber('entitlement')->middleware(['auth','throttle:30,1'])->name('remitova.entitlement.download');
Route::post('/invoices/{id}/apply-credit',[PortalController::class,'applyInvoiceCredit'])->whereNumber('id')->middleware(['auth','throttle:6,1'])->name('remitova.invoice-credit');
Route::post('/domains/search',[PortalController::class,'searchDomain'])->middleware('throttle:10,1')->name('remitova.domain-search');
Route::post('/domains/request',[PortalController::class,'requestDomain'])->middleware(['auth','throttle:6,1'])->name('remitova.domain-request');
Route::patch('/domains/{id}/auto-renew',[PortalController::class,'setDomainAutoRenew'])->whereNumber('id')->middleware(['auth','throttle:8,1'])->name('remitova.domain-auto-renew');
Route::post('/domains/{id}/manage',[PortalController::class,'manageDomain'])->whereNumber('id')->middleware(['auth','throttle:12,1'])->name('remitova.domain-manage');
Route::post('/seo/projects',[PortalController::class,'createSeoProject'])->middleware(['auth','throttle:8,1'])->name('remitova.seo-projects.store');
Route::post('/seo/services/purchase',[PortalController::class,'purchaseSeoService'])->middleware(['auth','throttle:5,1'])->name('remitova.seo-services.purchase');
Route::post('/seo/projects/{id}/rank-check',[PortalController::class,'checkSeoRankings'])->whereNumber('id')->middleware(['auth','throttle:5,1'])->name('remitova.seo-projects.rank-check');
Route::get('/hosting/services/{id}/credentials',[RemitovaAccountController::class,'revealServiceCredentials'])->whereNumber('id')->middleware(['auth','throttle:3,1'])->name('remitova.service-credentials');
Route::post('/hosting/services/{id}/panel',[RemitovaAccountController::class,'openServicePanel'])->whereNumber('id')->middleware(['auth','throttle:3,1'])->name('remitova.service-panel');
Route::post('/hosting/services/{id}/plan-change',[PortalController::class,'requestHostingPlanChange'])->whereNumber('id')->middleware(['auth','throttle:5,1'])->name('remitova.hosting.plan-change');
Route::post('/hosting/plan-changes/{id}/cancel',[PortalController::class,'cancelHostingPlanChange'])->whereNumber('id')->middleware(['auth','throttle:5,1'])->name('remitova.hosting.plan-change.cancel');
Route::post('/support/ticket',[PortalController::class,'submitTicket'])->middleware('throttle:8,1')->name('remitova.support-ticket');
Route::post('/support/tickets/{id}/reply',[PortalController::class,'replyToTicket'])->whereNumber('id')->middleware(['auth','throttle:8,1'])->name('remitova.support-ticket.reply');
Route::get('/status',[PortalController::class,'show'])->defaults('section','status')->name('remitova.status');
Route::get('/admin/remitova',[PortalController::class,'show'])->defaults('section','admin')->middleware(['auth','role:admin'])->name('remitova.admin');

Route::get('/admin/remitova/catalog',[RemitovaCatalogController::class,'index'])->middleware(['auth','role:admin'])->name('admin.remitova.catalog');
Route::get('/admin/remitova/isp',[IspPurchaseController::class,'adminIndex'])->middleware(['auth','role:admin'])->name('admin.remitova.isp');
Route::post('/admin/remitova/isp/settings',[IspPurchaseController::class,'saveIntegration'])->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.isp.settings');
Route::get('/admin/remitova/isp/console',[IspAdminBridgeController::class,'launch'])->middleware(['auth','role:admin','throttle:30,1'])->name('admin.remitova.isp.console');
Route::post('/portal/isp/workspace',[IspAdminBridgeController::class,'launchReseller'])->middleware(['auth','throttle:30,1'])->name('remitova.isp.workspace');
Route::post('/admin/remitova/isp/packages',[IspPurchaseController::class,'savePackage'])->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.isp.packages.store');
Route::post('/admin/remitova/isp/packages/{id}',[IspPurchaseController::class,'savePackage'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.isp.packages.update');
Route::post('/admin/remitova/isp/reseller-plans',[IspPurchaseController::class,'saveResellerPlan'])->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.isp.reseller-plans.store');
Route::post('/admin/remitova/isp/reseller-plans/{id}',[IspPurchaseController::class,'saveResellerPlan'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.isp.reseller-plans.update');
Route::post('/portal/isp/checkout',[IspPurchaseController::class,'customerCheckout'])->middleware(['auth','throttle:10,1'])->name('remitova.isp.checkout');
Route::post('/portal/isp/subscribe',[IspPurchaseController::class,'checkout'])->middleware(['auth','throttle:10,1'])->name('remitova.isp.subscribe');
Route::post('/portal/isp/access/{reference}',[IspAccessController::class,'sessionToken'])->middleware(['auth','throttle:10,1'])->where('reference','[A-Za-z0-9-]+')->name('remitova.isp.access');
Route::get('/admin/remitova/operations/projects/export',[RemitovaOperationsController::class,'exportProjectBriefs'])->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.projects.export');
Route::get('/admin/remitova/operations',[RemitovaOperationsController::class,'index'])->middleware(['auth','role:admin'])->name('admin.remitova.operations');
Route::get('/admin/remitova/orders',[App\Http\Controllers\Admin\AdminOrderFlowController::class,'index'])->middleware(['auth','role:admin'])->name('admin.remitova.orders');
Route::post('/admin/remitova/orders/fulfillments/{id}/retry',[App\Http\Controllers\Admin\AdminOrderFlowController::class,'retryFulfillment'])->whereNumber('id')->middleware(['auth','role:admin','throttle:30,1'])->name('admin.remitova.orders.fulfillments.retry');
Route::get('/admin/remitova/seo-services',[SeoResaleController::class,'index'])->middleware(['auth','role:admin'])->name('admin.remitova.seo-services');
Route::post('/admin/remitova/seo-services/products',[SeoResaleController::class,'saveProduct'])->middleware(['auth','role:admin'])->name('admin.remitova.seo-services.products.store');
Route::patch('/admin/remitova/seo-services/products/{id}',[SeoResaleController::class,'saveProduct'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.seo-services.products.update');
Route::post('/admin/remitova/seo-services/orders/{id}/retry',[SeoResaleController::class,'retry'])->whereNumber('id')->middleware(['auth','role:admin','throttle:3,1'])->name('admin.remitova.seo-services.orders.retry');
Route::patch('/admin/remitova/seo-services/orders/{id}/campaign',[SeoResaleController::class,'updateCampaign'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.seo-services.orders.campaign');
Route::post('/admin/remitova/seo-services/orders/{id}/indexing-refresh',[SeoResaleController::class,'refreshCampaignIndexing'])->whereNumber('id')->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.seo-services.orders.indexing-refresh');
Route::patch('/admin/remitova/operations/orders/{id}',[RemitovaOperationsController::class,'updateOrder'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.orders.update');
Route::patch('/admin/remitova/operations/instances/{id}',[RemitovaOperationsController::class,'updateInstance'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.instances.update');
Route::post('/admin/remitova/operations/instances/{id}/provision',[RemitovaOperationsController::class,'provisionInstance'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.instances.provision');
Route::post('/admin/remitova/operations/instances/{id}/hosting-action',[RemitovaOperationsController::class,'hostingAction'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.instances.hosting-action');
Route::post('/admin/remitova/operations/hosting-plan-changes/{id}/retry',[RemitovaOperationsController::class,'retryHostingPlanChange'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.hosting-plan-changes.retry');
Route::post('/admin/remitova/operations/servers',[RemitovaOperationsController::class,'storeServer'])->middleware(['auth','role:admin'])->name('admin.remitova.operations.servers.store');
Route::patch('/admin/remitova/operations/servers/{id}',[RemitovaOperationsController::class,'storeServer'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.servers.update');
Route::post('/admin/remitova/operations/servers/{id}/test',[RemitovaOperationsController::class,'testServer'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.servers.test');
Route::post('/admin/remitova/operations/servers/{id}/sync-packages',[RemitovaOperationsController::class,'syncServerPackages'])->whereNumber('id')->middleware(['auth','role:admin','throttle:3,1'])->name('admin.remitova.operations.servers.sync-packages');
Route::post('/admin/remitova/operations/servers/{id}/sync-accounts',[RemitovaOperationsController::class,'syncServerAccounts'])->whereNumber('id')->middleware(['auth','role:admin','throttle:3,1'])->name('admin.remitova.operations.servers.sync-accounts');
Route::post('/admin/remitova/operations/hosting-accounts/{id}/import',[RemitovaOperationsController::class,'importHostingAccount'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.hosting-accounts.import');
Route::patch('/admin/remitova/operations/servers/{id}/overdue-policy',[RemitovaOperationsController::class,'updateServerOverduePolicy'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.servers.overdue-policy');
Route::patch('/admin/remitova/operations/servers/{id}/auto-provision',[RemitovaOperationsController::class,'setAutoProvision'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.servers.auto-provision');
Route::post('/admin/remitova/operations/tax-rules',[RemitovaOperationsController::class,'storeTaxRule'])->middleware(['auth','role:admin'])->name('admin.remitova.operations.tax-rules.store');
Route::patch('/admin/remitova/operations/tax-rules/{id}',[RemitovaOperationsController::class,'storeTaxRule'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.tax-rules.update');
Route::delete('/admin/remitova/operations/tax-rules/{id}',[RemitovaOperationsController::class,'deleteTaxRule'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.tax-rules.delete');
Route::post('/admin/remitova/operations/api-credentials',[RemitovaOperationsController::class,'createApiCredential'])->middleware(['auth','role:admin'])->name('admin.remitova.operations.api-credentials.store');
Route::post('/admin/remitova/operations/api-credentials/{id}/rotate',[RemitovaOperationsController::class,'rotateApiCredential'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.operations.api-credentials.rotate');
Route::delete('/admin/remitova/operations/api-credentials/{id}',[RemitovaOperationsController::class,'revokeApiCredential'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.api-credentials.revoke');
Route::put('/admin/remitova/operations/integrations/{provider}',[RemitovaOperationsController::class,'saveIntegration'])->where('provider','[a-z_]+')->middleware(['auth','role:admin'])->name('admin.remitova.operations.integrations.update');
Route::get('/admin/remitova/operations/invoices/export',[RemitovaOperationsController::class,'exportInvoices'])->middleware(['auth','role:admin'])->name('admin.remitova.operations.invoices.export');
Route::get('/admin/remitova/operations/invoices/{id}/pdf',[PortalController::class,'downloadInvoicePdf'])->whereNumber('id')->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.invoices.pdf');
Route::post('/admin/remitova/operations/invoices/{id}/issue',[RemitovaOperationsController::class,'issueInvoice'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.invoices.issue');
Route::post('/admin/remitova/operations/invoices/{id}/payments',[RemitovaOperationsController::class,'recordPayment'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.invoices.payment');
Route::post('/admin/remitova/operations/client-credit',[RemitovaOperationsController::class,'adjustClientCredit'])->middleware(['auth','role:admin'])->name('admin.remitova.operations.client-credit');
Route::patch('/admin/remitova/operations/tickets/{id}',[RemitovaOperationsController::class,'updateTicket'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.tickets.update');
Route::post('/admin/remitova/operations/project-briefs/bulk-assign',[RemitovaOperationsController::class,'bulkAssignProjectBriefs'])->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.project-briefs.bulk-assign');
Route::patch('/admin/remitova/operations/project-briefs/{id}',[RemitovaOperationsController::class,'updateProjectBrief'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.operations.project-briefs.update');
Route::post('/admin/remitova/operations/project-briefs/{id}/delivery-status',[RemitovaOperationsController::class,'updateProjectDeliveryStatus'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-briefs.delivery-status');
Route::post('/admin/remitova/operations/project-briefs/{id}/proposals',[RemitovaOperationsController::class,'publishProjectProposal'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-briefs.proposals.publish');
Route::post('/admin/remitova/operations/project-briefs/{id}/estimate-assistance',[RemitovaOperationsController::class,'generateProjectEstimateAssistance'])->whereNumber('id')->middleware(['auth','role:admin','throttle:3,1'])->name('admin.remitova.operations.project-briefs.estimate-assistance');
Route::patch('/admin/remitova/operations/project-briefs/{id}/estimate-assistance/{assistanceId}',[RemitovaOperationsController::class,'reviewProjectEstimateAssistance'])->whereNumber('id')->whereNumber('assistanceId')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-briefs.estimate-assistance.review');
Route::post('/admin/remitova/operations/project-briefs/{id}/milestones',[RemitovaOperationsController::class,'storeProjectMilestone'])->whereNumber('id')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-milestones.store');
Route::post('/admin/remitova/operations/project-milestones/{milestoneId}/move',[RemitovaOperationsController::class,'moveProjectMilestone'])->whereNumber('milestoneId')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-milestones.move');
Route::patch('/admin/remitova/operations/project-milestones/{milestoneId}',[RemitovaOperationsController::class,'updateProjectMilestone'])->whereNumber('milestoneId')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-milestones.update');
Route::post('/admin/remitova/operations/project-milestones/{milestoneId}/files',[RemitovaOperationsController::class,'uploadProjectMilestoneFiles'])->whereNumber('milestoneId')->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.project-milestones.files.store');
Route::delete('/admin/remitova/operations/project-milestones/{milestoneId}/files/{fileId}',[RemitovaOperationsController::class,'deleteProjectMilestoneFile'])->whereNumber('milestoneId')->whereNumber('fileId')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-milestones.files.destroy');
Route::post('/admin/remitova/operations/project-milestones/{milestoneId}/files/{fileId}/restore',[RemitovaOperationsController::class,'restoreProjectMilestoneFile'])->whereNumber('milestoneId')->whereNumber('fileId')->middleware(['auth','role:admin','throttle:20,1'])->name('admin.remitova.operations.project-milestones.files.restore');
Route::post('/admin/remitova/operations/project-milestones/{milestoneId}/files/{fileId}/scan',[RemitovaOperationsController::class,'scanProjectMilestoneFile'])->whereNumber('milestoneId')->whereNumber('fileId')->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.project-milestones.files.scan');
Route::post('/admin/remitova/operations/project-milestones/{milestoneId}/files/{fileId}/replace',[RemitovaOperationsController::class,'replaceProjectMilestoneFile'])->whereNumber('milestoneId')->whereNumber('fileId')->middleware(['auth','role:admin','throttle:10,1'])->name('admin.remitova.operations.project-milestones.files.replace');
Route::post('/project-milestones/{milestoneId}/feedback',[PortalController::class,'submitProjectMilestoneFeedback'])->whereNumber('milestoneId')->middleware(['auth','throttle:10,1'])->name('remitova.project-milestones.feedback');
Route::get('/project-milestones/{milestoneId}/files/{fileId}',[PortalController::class,'downloadProjectMilestoneFile'])->whereNumber('milestoneId')->whereNumber('fileId')->middleware(['auth','throttle:20,1'])->name('remitova.project-milestones.files.download');
Route::get('/project-briefs/{id}/files/{index}',[PortalController::class,'downloadBriefFile'])->whereNumber('id')->whereNumber('index')->middleware('auth')->name('remitova.project-briefs.files.download');
Route::post('/admin/remitova/catalog/services',[RemitovaCatalogController::class,'storeService'])->middleware(['auth','role:admin'])->name('admin.remitova.catalog.services.store');
Route::put('/admin/remitova/catalog/services/{id}',[RemitovaCatalogController::class,'updateService'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.services.update');
Route::delete('/admin/remitova/catalog/services/{id}',[RemitovaCatalogController::class,'destroyService'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.services.delete');
Route::post('/admin/remitova/catalog/packages',[RemitovaCatalogController::class,'storePackage'])->middleware(['auth','role:admin'])->name('admin.remitova.catalog.packages.store');
Route::put('/admin/remitova/catalog/packages/{id}',[RemitovaCatalogController::class,'updatePackage'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.packages.update');
Route::delete('/admin/remitova/catalog/packages/{id}',[RemitovaCatalogController::class,'destroyPackage'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.packages.delete');
Route::patch('/admin/remitova/catalog/domains/{id}',[RemitovaCatalogController::class,'updateDomainRequest'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.domains.update');
Route::post('/admin/remitova/catalog/domains/{id}/register',[RemitovaCatalogController::class,'registerDomainRequest'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.catalog.domains.register');
Route::post('/admin/remitova/catalog/domain-renewals/{id}/retry',[RemitovaCatalogController::class,'retryDomainRenewal'])->whereNumber('id')->middleware(['auth','role:admin','throttle:5,1'])->name('admin.remitova.catalog.domain-renewals.retry');
Route::post('/admin/remitova/catalog/domain-pricing',[RemitovaCatalogController::class,'storeDomainPricing'])->middleware(['auth','role:admin'])->name('admin.remitova.catalog.domain-pricing.store');
Route::delete('/admin/remitova/catalog/domain-pricing/{id}',[RemitovaCatalogController::class,'deleteDomainPricing'])->whereNumber('id')->middleware(['auth','role:admin'])->name('admin.remitova.catalog.domain-pricing.delete');

Route::get('/services/{category}/{service}',[PortalController::class,'serviceDetail'])->where(['category'=>'[a-z0-9-]+','service'=>'[a-z0-9-]+'])->name('remitova.service-detail');

// Retired listing writes must fail explicitly rather than returning a method-not-allowed response.
$retireListingRequest = static function (\Illuminate\Http\Request $request) {
    if (in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
        return redirect('/admin/remitova/operations', 302);
    }
    abort(410, 'Automotive listing workflows are retired. Use the Remitova service catalog and operations workspace.');
};
Route::any('/admin/listings', $retireListingRequest)->middleware(['auth', 'role:admin'])->name('admin.listings.retired');
Route::any('/admin/listings/{legacyPath}', $retireListingRequest)->where('legacyPath', '.*')
    ->middleware(['auth', 'role:admin'])->name('admin.listings.retired.path');

Route::get('/knowledgebase', [RemitovaKnowledgeBaseController::class, 'index'])->middleware('throttle:60,1')->name('remitova.knowledge.index');
Route::get('/knowledgebase/{slug}', [RemitovaKnowledgeBaseController::class, 'article'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('remitova.knowledge.article');
Route::get('/admin/remitova/knowledge', [RemitovaKnowledgeController::class, 'index'])->middleware(['auth', 'role:admin'])->name('admin.remitova.knowledge.index');
Route::post('/admin/remitova/knowledge', [RemitovaKnowledgeController::class, 'store'])->middleware(['auth', 'role:admin'])->name('admin.remitova.knowledge.store');
Route::patch('/admin/remitova/knowledge/{id}', [RemitovaKnowledgeController::class, 'update'])->whereNumber('id')->middleware(['auth', 'role:admin'])->name('admin.remitova.knowledge.update');
Route::delete('/admin/remitova/knowledge/{id}', [RemitovaKnowledgeController::class, 'destroy'])->whereNumber('id')->middleware(['auth', 'role:admin'])->name('admin.remitova.knowledge.delete');

// Role-based portal hub: selector + Technician/Reseller/Affiliate/Vendor dashboards.
Route::get('/portals', [\App\Http\Controllers\PortalHubController::class, 'index'])
    ->middleware(['auth', 'portal.session'])->name('portals.hub');
Route::get('/portals/{portal}', [\App\Http\Controllers\PortalHubController::class, 'show'])
    ->where('portal', 'admin|client|sales|technician|reseller|isp|affiliate|vendor')
    ->middleware(['auth', 'portal.session'])->name('portals.show');

Route::get('/{section}/{page?}',[PortalController::class,'show'])
    ->where('section','services|packages|hosting|isp|domains|billing|invoices|quotes|orders|support|knowledgebase|announcements|status|seo|smm|monitoring|ai|integrations|github|developers|tenants|admin|clients|reports|automation|modules|security|projects|profile|about|contact')
    ->where('page','.*')->name('remitova.section');
