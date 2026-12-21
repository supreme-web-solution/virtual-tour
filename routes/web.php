<?php

use App\Http\Controllers\AgencySiteController;
use App\Http\Controllers\AgentFinderController;
use App\Http\Controllers\AI\AiStudioController;
use App\Http\Controllers\AI\GenerationController;
use App\Http\Controllers\AI\PhotoAnalysisController;
use App\Http\Controllers\AI\PhotoPanoramaController;
use App\Http\Controllers\AI\ScenePlanController;
use App\Http\Controllers\AiCalling\ActivityController as AiCallingActivityController;
use App\Http\Controllers\AiCalling\AgentController as AiCallingAgentController;
use App\Http\Controllers\AiCalling\CampaignController as AiCallingCampaignController;
use App\Http\Controllers\AiCalling\HistoryController as AiCallingHistoryController;
use App\Http\Controllers\AiCalling\NumberController as AiCallingNumberController;
use App\Http\Controllers\AiCalling\OverviewController as AiCallingOverviewController;
use App\Http\Controllers\AiCalling\ProspectPickerController as AiCallingProspectPickerController;
use App\Http\Controllers\AiCalling\TestCallController as AiCallingTestCallController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\BillingCheckoutController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientPortalController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CrmActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionMakerController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\GoogleConnectionController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MediaAssetController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OutreachController;
use App\Http\Controllers\PanoramaCaptureController;
use App\Http\Controllers\PaymentAccountController;
use App\Http\Controllers\PhotoEnhanceController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyImportController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ProspectController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\PublicProposalController;
use App\Http\Controllers\PublicTourController;
use App\Http\Controllers\PublicTourEngagementController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TourCreateController;
use App\Http\Controllers\TourFloorplanController;
use App\Http\Controllers\TourHotspotController;
use App\Http\Controllers\TourLeadTestController;
use App\Http\Controllers\TourPublishController;
use App\Http\Controllers\TourSceneController;
use App\Http\Controllers\TourStreetViewController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\Videos\PublicVideoController;
use App\Http\Controllers\Videos\VideoActionController;
use App\Http\Controllers\Videos\VideoProjectController;
use App\Http\Controllers\Videos\VideoShotController;
use App\Http\Controllers\VirtualTourController;
use App\Http\Controllers\Webhooks\RetellWebhookController;
use App\Http\Controllers\Webhooks\SkyboxWebhookController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\EnsureCameraCaptureEnabled;
use App\Services\Agency\SiteAddress;
use Illuminate\Support\Facades\Route;

// No landing page: visitors go to the login page, signed-in users to the dashboard.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

// Public legal pages, linked from sign-up.
Route::get('terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('privacy', [LegalController::class, 'privacy'])->name('legal.privacy');

Route::middleware(['auth', 'verified', 'workspace', 'onboarded'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('onboarding/creator', [OnboardingController::class, 'creator'])->name('onboarding.creator');

    Route::get('website', [WebsiteController::class, 'edit'])->name('website.edit');
    Route::put('website', [WebsiteController::class, 'update'])->name('website.update');
    Route::post('website/publish', [WebsiteController::class, 'publish'])->name('website.publish');
    Route::patch('website/enquiries/{enquiry}', [WebsiteController::class, 'markEnquiryRead'])->name('website.enquiries.read');
    Route::post('website/enquiries/{enquiry}/prospect', [ProspectController::class, 'fromEnquiry'])->name('website.enquiries.prospect');

    Route::get('packages', [ServicePackageController::class, 'index'])->name('packages.index');
    Route::post('packages', [ServicePackageController::class, 'store'])->name('packages.store');
    Route::put('packages/{package}', [ServicePackageController::class, 'update'])->name('packages.update');
    Route::patch('packages/{package}/move', [ServicePackageController::class, 'move'])->name('packages.move');
    Route::delete('packages/{package}', [ServicePackageController::class, 'destroy'])->name('packages.destroy');

    Route::get('prospects', [ProspectController::class, 'index'])->name('prospects.index');
    Route::post('prospects', [ProspectController::class, 'store'])->name('prospects.store');
    Route::get('prospects/export', [ProspectController::class, 'export'])->middleware('throttle:10,1')->name('prospects.export');
    Route::post('prospects/import', [ProspectController::class, 'import'])->middleware('throttle:10,1')->name('prospects.import');
    Route::get('prospects/import/template/{format}', [ProspectController::class, 'importTemplate'])->where('format', 'csv|xlsx')->name('prospects.import.template');
    Route::post('prospects/bulk', [ProspectController::class, 'bulk'])->name('prospects.bulk');
    Route::get('discover', [DiscoveryController::class, 'index'])->name('discover.index');
    Route::post('discover', [DiscoveryController::class, 'store'])->middleware('throttle:10,1')->name('discover.store');
    Route::post('discover/{search}/add', [DiscoveryController::class, 'add'])->name('discover.add');
    Route::delete('discover', [DiscoveryController::class, 'clear'])->name('discover.clear');
    Route::delete('discover/{search}', [DiscoveryController::class, 'destroy'])->name('discover.destroy');
    Route::get('decision-makers', [DecisionMakerController::class, 'index'])->name('decision-makers.index');
    Route::post('decision-makers', [DecisionMakerController::class, 'store'])->middleware('throttle:10,1')->name('decision-makers.store');
    Route::post('decision-makers/{search}/add', [DecisionMakerController::class, 'add'])->name('decision-makers.add');
    Route::delete('decision-makers/{search}', [DecisionMakerController::class, 'destroy'])->name('decision-makers.destroy');
    Route::get('agent-finder', [AgentFinderController::class, 'index'])->name('agent-finder.index');
    Route::post('agent-finder', [AgentFinderController::class, 'store'])->middleware('throttle:10,1')->name('agent-finder.store');
    Route::post('agent-finder/{search}/add', [AgentFinderController::class, 'add'])->name('agent-finder.add');
    Route::delete('agent-finder/{search}', [AgentFinderController::class, 'destroy'])->name('agent-finder.destroy');
    Route::prefix('ai-calling')->name('ai-calling.')->middleware('ai-calling')->group(function () {
        Route::get('/', [AiCallingOverviewController::class, 'index'])->name('index');
        Route::post('kill-switch', [AiCallingOverviewController::class, 'toggleKillSwitch'])->name('kill-switch');
        Route::post('recording', [AiCallingOverviewController::class, 'toggleRecording'])->name('recording');
        Route::post('call-emails', [AiCallingOverviewController::class, 'toggleCallEmails'])->name('call-emails');

        Route::get('agents', [AiCallingAgentController::class, 'index'])->name('agents.index');
        Route::post('agents', [AiCallingAgentController::class, 'store'])->name('agents.store');
        Route::put('agents/{agent}', [AiCallingAgentController::class, 'update'])->whereNumber('agent')->name('agents.update');
        Route::delete('agents/{agent}', [AiCallingAgentController::class, 'destroy'])->whereNumber('agent')->name('agents.destroy');
        Route::post('agents/{agent}/publish', [AiCallingAgentController::class, 'publish'])->whereNumber('agent')->name('agents.publish');

        Route::get('campaigns', [AiCallingCampaignController::class, 'index'])->name('campaigns.index');
        Route::post('campaigns', [AiCallingCampaignController::class, 'store'])->name('campaigns.store');
        Route::post('campaigns/{campaign}/prospects', [AiCallingCampaignController::class, 'addProspects'])->whereNumber('campaign')->name('campaigns.prospects');
        Route::post('campaigns/{campaign}/status', [AiCallingCampaignController::class, 'setStatus'])->whereNumber('campaign')->name('campaigns.status');
        Route::post('campaigns/bulk-delete', [AiCallingCampaignController::class, 'bulkDestroy'])->name('campaigns.bulk-destroy');
        Route::delete('campaigns/{campaign}', [AiCallingCampaignController::class, 'destroy'])->whereNumber('campaign')->name('campaigns.destroy');
        Route::get('prospects', AiCallingProspectPickerController::class)->name('prospects');

        Route::post('test-calls', [AiCallingTestCallController::class, 'store'])->middleware('throttle:test-calls')->name('test-calls.store');
        Route::get('test-calls/active', [AiCallingTestCallController::class, 'active'])->name('test-calls.active');
        Route::get('test-calls/{session}', [AiCallingTestCallController::class, 'show'])->whereNumber('session')->name('test-calls.show');
        Route::post('test-calls/{session}/end', [AiCallingTestCallController::class, 'end'])->whereNumber('session')->name('test-calls.end');

        Route::get('history', [AiCallingHistoryController::class, 'index'])->name('history');
        Route::get('history/{session}/transcript', [AiCallingHistoryController::class, 'transcript'])->whereNumber('session')->name('history.transcript');
        Route::get('history/{session}/recording', [AiCallingHistoryController::class, 'recording'])->whereNumber('session')->name('history.recording');
        Route::get('activity', AiCallingActivityController::class)->name('activity');

        Route::get('numbers/free', [AiCallingNumberController::class, 'free'])->name('numbers.free');
        Route::get('numbers/search', [AiCallingNumberController::class, 'search'])->middleware('throttle:30,1')->name('numbers.search');
        Route::post('numbers', [AiCallingNumberController::class, 'store'])->middleware('throttle:10,1')->name('numbers.store');
        Route::post('numbers/buy', [AiCallingNumberController::class, 'buy'])->middleware('throttle:5,1')->name('numbers.buy');
        Route::post('numbers/verify', [AiCallingNumberController::class, 'verify'])->middleware('throttle:5,1')->name('numbers.verify');
        Route::delete('numbers/orders/{order}', [AiCallingNumberController::class, 'cancelOrder'])->whereNumber('order')->name('numbers.orders.destroy');
        Route::put('numbers/{number}/forwarding', [AiCallingNumberController::class, 'forward'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.forwarding');
        Route::delete('numbers/{number}', [AiCallingNumberController::class, 'destroy'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.destroy');
    });

    Route::get('pipeline', [PipelineController::class, 'index'])->name('pipeline.index');
    Route::get('prospects/{prospect}', [ProspectController::class, 'show'])->name('prospects.show');
    Route::put('prospects/{prospect}', [ProspectController::class, 'update'])->name('prospects.update');
    Route::delete('prospects/{prospect}', [ProspectController::class, 'destroy'])->name('prospects.destroy');
    Route::post('prospects/{prospect}/email-lookup', [ProspectController::class, 'lookupEmail'])->middleware('throttle:10,1')->name('prospects.email-lookup');
    Route::patch('prospects/{prospect}/stage', [ProspectController::class, 'stage'])->name('prospects.stage');
    Route::post('prospects/{prospect}/activities', [CrmActivityController::class, 'storeForProspect'])->name('prospects.activities.store');
    Route::post('prospects/{prospect}/write', [OutreachController::class, 'write'])->middleware('throttle:20,1')->name('prospects.write');
    Route::post('prospects/{prospect}/email', [OutreachController::class, 'email'])->middleware('throttle:10,1')->name('prospects.email');
    Route::delete('activities/{activity}', [CrmActivityController::class, 'destroy'])->name('activities.destroy');
    Route::post('prospects/{prospect}/convert', [ProspectController::class, 'convert'])->name('prospects.convert');

    Route::get('proposals', [ProposalController::class, 'index'])->name('proposals.index');
    Route::post('proposals', [ProposalController::class, 'store'])->name('proposals.store');
    Route::get('proposals/{proposal}', [ProposalController::class, 'edit'])->name('proposals.edit');
    Route::put('proposals/{proposal}', [ProposalController::class, 'update'])->name('proposals.update');
    Route::delete('proposals/{proposal}', [ProposalController::class, 'destroy'])->name('proposals.destroy');
    Route::get('proposals/{proposal}/pdf', [ProposalController::class, 'pdf'])->middleware('throttle:20,1')->name('proposals.pdf');
    Route::post('proposals/{proposal}/package', [ProposalController::class, 'applyPackage'])->name('proposals.package');
    Route::post('proposals/{proposal}/write', [ProposalController::class, 'write'])->middleware('throttle:10,1')->name('proposals.write');
    Route::post('proposals/{proposal}/send', [ProposalController::class, 'send'])->middleware('throttle:10,1')->name('proposals.send');

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
    Route::patch('clients/{client}/properties', [ClientController::class, 'properties'])->name('clients.properties');
    Route::post('clients/{client}/activities', [CrmActivityController::class, 'storeForClient'])->name('clients.activities.store');

    Route::post('clients/{client}/portal', ClientPortalController::class)->middleware('throttle:10,1')->name('clients.portal');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('throttle:30,1')->name('invoices.store');
    Route::put('invoices/settings', [InvoiceController::class, 'settings'])->name('invoices.settings');
    Route::put('invoices/payment-accounts/{provider}', [PaymentAccountController::class, 'store'])->middleware('throttle:10,1')->name('payment-accounts.store');
    Route::patch('invoices/payment-accounts/{provider}', [PaymentAccountController::class, 'update'])->name('payment-accounts.update');
    Route::delete('invoices/payment-accounts/{provider}', [PaymentAccountController::class, 'destroy'])->name('payment-accounts.destroy');
    Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->middleware('throttle:20,1')->name('invoices.send');
    Route::post('invoices/{invoice}/paid', [InvoiceController::class, 'paid'])->name('invoices.paid');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::post('hosting', [InvoiceController::class, 'storeHosting'])->name('hosting.store');
    Route::patch('hosting/{hosting}', [InvoiceController::class, 'updateHosting'])->name('hosting.update');
    Route::delete('hosting/{hosting}', [InvoiceController::class, 'destroyHosting'])->name('hosting.destroy');

    Route::get('resources', ResourceController::class)->name('resources.index');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::patch('projects/{project}/status', [ProjectController::class, 'status'])->name('projects.status');
    Route::post('projects/{project}/review', [ProjectController::class, 'requestReview'])->middleware('throttle:10,1')->name('projects.review');
    Route::post('projects/{project}/messages', [ProjectController::class, 'message'])->middleware('throttle:30,1')->name('projects.messages');

    Route::resource('properties', PropertyController::class);
    Route::post('properties/{property}/duplicate', [PropertyController::class, 'duplicate'])->name('properties.duplicate');

    // Shooting 360° photos with the phone; 404 while switched off.
    Route::middleware(EnsureCameraCaptureEnabled::class)->prefix('capture')->name('capture.')->group(function () {
        Route::get('/', [PanoramaCaptureController::class, 'index'])->name('index');
        Route::post('/', [PanoramaCaptureController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('{capture}', [PanoramaCaptureController::class, 'show'])->name('show');
        Route::post('{capture}/frames', [PanoramaCaptureController::class, 'frame'])->middleware('throttle:200,1')->name('frames');
        Route::post('{capture}/finish', [PanoramaCaptureController::class, 'finish'])->middleware('throttle:10,1')->name('finish');
        Route::delete('{capture}', [PanoramaCaptureController::class, 'destroy'])->name('destroy');
    });

    Route::get('media', [MediaAssetController::class, 'index'])->name('media.index');
    Route::post('media/signature', [MediaAssetController::class, 'signature'])
        ->middleware('throttle:60,1')
        ->name('media.signature');
    Route::post('media', [MediaAssetController::class, 'store'])
        ->middleware('throttle:120,1')
        ->name('media.store');
    Route::patch('media/{media}', [MediaAssetController::class, 'update'])->name('media.update');
    Route::delete('media', [MediaAssetController::class, 'destroyMany'])->name('media.destroy-many');
    Route::delete('media/{media}', [MediaAssetController::class, 'destroy'])->name('media.destroy');
    Route::get('media/pick', [MediaAssetController::class, 'pick'])->name('media.pick');
    Route::get('media/enhance/options', [PhotoEnhanceController::class, 'options'])->name('media.enhance.options');
    Route::post('media/{media}/enhance', [PhotoEnhanceController::class, 'store'])->middleware('throttle:20,1')->name('media.enhance');
    Route::get('media/enhancements/{generation}', [PhotoEnhanceController::class, 'show'])->name('media.enhancements.show');

    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('analytics/export', [AnalyticsController::class, 'export'])->middleware('throttle:20,1')->name('analytics.export');
    Route::patch('leads/{lead}', [AnalyticsController::class, 'markLead'])->name('leads.mark');
    Route::delete('leads/{lead}', [AnalyticsController::class, 'destroyLead'])->name('leads.destroy');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('billing/checkout', [BillingCheckoutController::class, 'store'])->middleware('throttle:10,1')->name('billing.checkout');
    Route::post('billing/subscription/cancel', [BillingCheckoutController::class, 'cancel'])->middleware('throttle:10,1')->name('billing.subscription.cancel');
    Route::post('billing/subscription/card', [BillingCheckoutController::class, 'card'])->middleware('throttle:10,1')->name('billing.subscription.card');
    Route::get('billing/return/{reference}', [BillingCheckoutController::class, 'return'])->middleware('throttle:30,1')->name('billing.return');

    Route::get('brand', [BrandController::class, 'index'])->name('brand.index');
    Route::get('brand/logos', [BrandController::class, 'logos'])->name('brand.logos');
    Route::patch('brand', [BrandController::class, 'update'])->name('brand.update');
    Route::patch('brand/channel', [BrandController::class, 'updateChannel'])->name('brand.channel.update');
    Route::post('brand/domain', [BrandController::class, 'storeDomain'])->middleware('throttle:10,1')->name('brand.domain.store');
    Route::post('brand/domain/verify', [BrandController::class, 'verifyDomain'])->middleware('throttle:20,1')->name('brand.domain.verify');
    Route::delete('brand/domain', [BrandController::class, 'destroyDomain'])->name('brand.domain.destroy');

    Route::get('imports', [PropertyImportController::class, 'index'])->name('imports.index');
    Route::post('imports', [PropertyImportController::class, 'store'])->middleware('throttle:10,1')->name('imports.store');
    Route::get('imports/{import}', [PropertyImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{import}/complete', [PropertyImportController::class, 'complete'])->name('imports.complete');

    Route::get('team', [TeamController::class, 'index'])->name('team.index');
    Route::patch('team/workspace', [TeamController::class, 'rename'])->name('team.rename');
    Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invite');
    Route::delete('team/invitations/{invitation}', [TeamController::class, 'revokeInvitation'])->name('team.invitations.revoke');
    Route::post('team/invitations/{invitation}/resend', [TeamController::class, 'resendInvitation'])->middleware('throttle:10,1')->name('team.invitations.resend');

    Route::post('comments', [CommentController::class, 'store'])->middleware('throttle:60,1')->name('comments.store');
    Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::patch('team/members/{member}', [TeamController::class, 'updateRole'])->name('team.members.update');
    Route::delete('team/members/{member}', [TeamController::class, 'remove'])->name('team.members.remove');
    Route::post('workspaces/{workspace}/switch', [TeamController::class, 'switch'])->name('workspaces.switch');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:10,1')->name('workspaces.store');
    Route::delete('workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->name('workspaces.destroy');

    Route::resource('videos', VideoProjectController::class)->except(['edit']);
    Route::delete('videos', [VideoProjectController::class, 'destroyMany'])->name('videos.destroy-many');
    Route::scopeBindings()->group(function () {
        Route::put('videos/{video}/shots/order', [VideoShotController::class, 'reorder'])->name('videos.shots.reorder');
        Route::patch('videos/{video}/shots/{shot}', [VideoShotController::class, 'update'])->name('videos.shots.update');
        Route::delete('videos/{video}/shots/{shot}', [VideoShotController::class, 'destroy'])->name('videos.shots.destroy');
        Route::post('videos/{video}/shots/{shot}/regenerate', [VideoActionController::class, 'regenerateShot'])->middleware('throttle:30,1')->name('videos.shots.regenerate');
    });
    Route::post('videos/{video}/clips', [VideoActionController::class, 'generateClips'])->middleware('throttle:20,1')->name('videos.clips.generate');
    Route::post('videos/{video}/music', [VideoActionController::class, 'generateMusic'])->middleware('throttle:20,1')->name('videos.music.generate');
    Route::post('videos/{video}/render', [VideoActionController::class, 'render'])->middleware('throttle:20,1')->name('videos.render');
    Route::post('videos/{video}/publish', [VideoActionController::class, 'publish'])->name('videos.publish');
    Route::delete('videos/{video}/publish', [VideoActionController::class, 'unpublish'])->name('videos.unpublish');

    // One-click tour creation (the Create tour dialog).
    Route::get('tours/create/options', [TourCreateController::class, 'options'])->name('tours.create.options');
    Route::post('tours/create/describe', [TourCreateController::class, 'describe'])->middleware('throttle:10,1')->name('tours.create.describe');
    Route::post('tours/create/photos', [TourCreateController::class, 'photos'])->middleware('throttle:10,1')->name('tours.create.photos');
    Route::post('tours/create/panoramas', [TourCreateController::class, 'panoramas'])->middleware('throttle:20,1')->name('tours.create.panoramas');
    Route::post('tours/create/link/{import}', [TourCreateController::class, 'link'])->middleware('throttle:10,1')->name('tours.create.link');
    Route::get('tours/{tour}/progress', [TourCreateController::class, 'progress'])->name('tours.progress');

    Route::get('tours', [VirtualTourController::class, 'index'])->name('tours.index');
    Route::post('tours', [VirtualTourController::class, 'store'])->name('tours.store');
    Route::get('tours/{tour}/edit', [VirtualTourController::class, 'edit'])->name('tours.edit');
    Route::patch('tours/{tour}', [VirtualTourController::class, 'update'])->name('tours.update');
    Route::delete('tours', [VirtualTourController::class, 'destroyMany'])->name('tours.destroy-many');
    Route::delete('tours/{tour}', [VirtualTourController::class, 'destroy'])->name('tours.destroy');
    Route::get('tours/{tour}/preview', [PublicTourController::class, 'preview'])->name('tours.preview');
    Route::post('tours/{tour}/lead-test', TourLeadTestController::class)->middleware('throttle:5,1')->name('tours.lead-test');
    Route::get('tours/{tour}/street-view', [TourStreetViewController::class, 'show'])->name('tours.street-view.show');
    Route::post('tours/{tour}/street-view', [TourStreetViewController::class, 'store'])->middleware('throttle:10,1')->name('tours.street-view.store');
    Route::delete('tours/{tour}/street-view/{scene}', [TourStreetViewController::class, 'destroy'])->name('tours.street-view.destroy');
    Route::get('integrations/google/connect', [GoogleConnectionController::class, 'connect'])->name('google.connect');
    Route::get('integrations/google/callback', [GoogleConnectionController::class, 'callback'])->name('google.callback');
    Route::delete('integrations/google', [GoogleConnectionController::class, 'disconnect'])->name('google.disconnect');
    Route::post('tours/{tour}/publish', [TourPublishController::class, 'store'])->name('tours.publish');
    Route::delete('tours/{tour}/publish', [TourPublishController::class, 'destroy'])->name('tours.unpublish');

    Route::scopeBindings()->group(function () {
        Route::post('tours/{tour}/scenes', [TourSceneController::class, 'store'])->name('tours.scenes.store');
        Route::put('tours/{tour}/scenes/order', [TourSceneController::class, 'reorder'])->name('tours.scenes.reorder');
        Route::patch('tours/{tour}/scenes/{scene}', [TourSceneController::class, 'update'])->name('tours.scenes.update');
        Route::post('tours/{tour}/scenes/{scene}/duplicate', [TourSceneController::class, 'duplicate'])->name('tours.scenes.duplicate');
        Route::delete('tours/{tour}/scenes/{scene}', [TourSceneController::class, 'destroy'])->name('tours.scenes.destroy');

        Route::post('tours/{tour}/scenes/{scene}/hotspots', [TourHotspotController::class, 'store'])->name('tours.hotspots.store');
        Route::patch('tours/{tour}/hotspots/{hotspot}', [TourHotspotController::class, 'update'])->name('tours.hotspots.update');
        Route::delete('tours/{tour}/hotspots/{hotspot}', [TourHotspotController::class, 'destroy'])->name('tours.hotspots.destroy');

        Route::post('tours/{tour}/floorplans', [TourFloorplanController::class, 'store'])->name('tours.floorplans.store');
        Route::patch('tours/{tour}/floorplans/{floorplan}', [TourFloorplanController::class, 'update'])->name('tours.floorplans.update');
        Route::delete('tours/{tour}/floorplans/{floorplan}', [TourFloorplanController::class, 'destroy'])->name('tours.floorplans.destroy');
        Route::put('tours/{tour}/floorplans/{floorplan}/markers', [TourFloorplanController::class, 'placeMarker'])->name('tours.floorplans.markers.place');
        Route::delete('tours/{tour}/floorplans/{floorplan}/markers', [TourFloorplanController::class, 'removeMarker'])->name('tours.floorplans.markers.remove');
    });
});

Route::middleware(['auth', 'verified', 'workspace', 'onboarded'])->prefix('ai-studio')->name('ai-studio.')->group(function () {
    Route::get('/', [AiStudioController::class, 'index'])->name('index');
    Route::get('styles', [AiStudioController::class, 'styles'])->name('styles');

    Route::post('plans', [ScenePlanController::class, 'store'])->middleware('throttle:20,1')->name('plans.store');
    Route::get('plans/{plan}', [ScenePlanController::class, 'show'])->name('plans.show');
    Route::post('plans/{plan}/generate', [ScenePlanController::class, 'generate'])->middleware('throttle:20,1')->name('plans.generate');

    Route::post('analyses', [PhotoAnalysisController::class, 'store'])->middleware('throttle:20,1')->name('analyses.store');
    Route::get('analyses/{analysis}', [PhotoAnalysisController::class, 'show'])->name('analyses.show');
    Route::post('analyses/{analysis}/convert', [PhotoAnalysisController::class, 'convert'])->middleware('throttle:20,1')->name('analyses.convert');

    Route::post('photo-panoramas', [PhotoPanoramaController::class, 'store'])->middleware('throttle:20,1')->name('photo-panoramas.store');

    Route::post('generations/{generation}/regenerate', [GenerationController::class, 'regenerate'])->middleware('throttle:20,1')->name('generations.regenerate');
    Route::post('generations/{generation}/cancel', [GenerationController::class, 'cancel'])->name('generations.cancel');
});

// Invitation links work for guests (they are asked to sign in or register first).
Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('invitations.accept');

Route::post('webhooks/retell', RetellWebhookController::class)->middleware('throttle:600,1')->name('webhooks.retell');

Route::post('webhooks/skybox', SkyboxWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.skybox');

Route::prefix('t/{publicId}')->where(['publicId' => '[a-z0-9]{12}'])->name('tours.public.')->group(function () {
    Route::post('visits', [PublicTourEngagementController::class, 'startVisit'])->middleware('throttle:60,1')->name('visits');
    Route::post('events', [PublicTourEngagementController::class, 'events'])->middleware('throttle:240,1')->name('events');
    Route::post('leads', [PublicTourEngagementController::class, 'lead'])->middleware(['throttle:20,1', 'throttle:200,60'])->name('leads');
    Route::post('reports', [PublicTourEngagementController::class, 'report'])->middleware('throttle:5,1')->name('reports');
});

Route::prefix('v/{publicId}')->where(['publicId' => '[a-z0-9]{12}'])->name('videos.public.')->group(function () {
    Route::post('events', [PublicVideoController::class, 'event'])->middleware('throttle:120,1')->name('events');
    Route::get('download', [PublicVideoController::class, 'download'])->middleware('throttle:30,1')->name('download');
});

Route::get('v/{publicId}/{slug?}', [PublicVideoController::class, 'show'])
    ->where('publicId', '[a-z0-9]{12}')
    ->name('videos.public');

Route::get('c/{slug}', ChannelController::class)
    ->where('slug', '[a-z0-9][a-z0-9\-]{1,38}[a-z0-9]')
    ->name('channel.show');

Route::get('t/{publicId}/{slug?}', [PublicTourController::class, 'show'])
    ->where('publicId', '[a-z0-9]{12}')
    ->name('tours.public');

// Asked by the web server before issuing a certificate for a custom domain.
Route::get('domains/tls-check', [BrandController::class, 'tlsCheck'])->middleware('throttle:120,1')->name('domains.tls-check');

// Unsubscribe from an agency's outreach emails (the token is encrypted).
Route::get('unsubscribe/{token}', [UnsubscribeController::class, 'show'])->where('token', '[A-Za-z0-9+/=]+')->middleware('throttle:30,1')->name('outreach.unsubscribe');
Route::post('unsubscribe/{token}', [UnsubscribeController::class, 'store'])->where('token', '[A-Za-z0-9+/=]+')->middleware('throttle:30,1')->name('outreach.unsubscribe.store');

// A proposal's public link: read, accept or decline (the token is random).
Route::get('proposal/{token}', [PublicProposalController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('proposals.public');
Route::get('proposal/{token}/pdf', [PublicProposalController::class, 'pdf'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('proposals.public.pdf');
Route::post('proposal/{token}/accept', [PublicProposalController::class, 'accept'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('proposals.public.accept');
Route::post('proposal/{token}/decline', [PublicProposalController::class, 'decline'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('proposals.public.decline');

// A client's private portal (the token in the link is random).
Route::prefix('invoice/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1')->name('invoices.')->group(function () {
    Route::get('/', [PublicInvoiceController::class, 'show'])->name('public');
    Route::get('pdf', [PublicInvoiceController::class, 'pdf'])->name('public.pdf');
    Route::post('pay/{provider}', [InvoicePaymentController::class, 'store'])->middleware('throttle:10,1,invoice-pay')->name('public.pay');
    Route::get('return/{reference}', [InvoicePaymentController::class, 'complete'])->name('public.return');
});

// A provider saying "something happened": we then ask it what.
Route::post('webhooks/payments/{key}', [InvoicePaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.payments');

Route::prefix('portal/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1')->name('portal.')->group(function () {
    Route::get('/', [PortalController::class, 'show'])->name('show');
    Route::get('tours/{tour}', [PortalController::class, 'tour'])->name('tour');
    Route::post('requests', [PortalController::class, 'newProject'])->middleware('throttle:5,1,portal-request')->name('requests');
    Route::post('projects/{project}/approve', [PortalController::class, 'approve'])->middleware('throttle:10,1,portal-approve')->name('approve');
    Route::post('projects/{project}/changes', [PortalController::class, 'changes'])->middleware('throttle:10,1,portal-changes')->name('changes');
    Route::post('projects/{project}/messages', [PortalController::class, 'message'])->middleware('throttle:10,1,portal-message')->name('messages');
});

// Agency websites live at the top level: tourverse.com/{agency}. They are
// fallback routes, so every page of the app itself always wins.
Route::get('{agency}', [AgencySiteController::class, 'show'])
    ->where('agency', SiteAddress::PATTERN)
    ->fallback()
    ->name('agency.site');
Route::get('{agency}/{page}', [AgencySiteController::class, 'show'])
    ->where('agency', SiteAddress::PATTERN)
    ->where('page', 'services|gallery|pricing|about|contact')
    ->fallback()
    ->name('agency.site.page');
Route::post('{agency}/enquiries', [AgencySiteController::class, 'enquire'])
    ->where('agency', SiteAddress::PATTERN)
    ->middleware(['throttle:10,1', 'throttle:60,60'])
    ->fallback()
    ->name('agency.site.enquiries');

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
