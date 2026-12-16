<?php
/** @var App\Core\Router $router */

use App\Controllers\Admin\GymController as AdminGyms;
use App\Controllers\AdjustController;
use App\Controllers\AuthController;
use App\Controllers\AutomationController;
use App\Controllers\BillingController;
use App\Controllers\ClaimController;
use App\Controllers\DashboardController;
use App\Controllers\DeskController;
use App\Controllers\HomeController;
use App\Controllers\ImportController;
use App\Controllers\JoinController;
use App\Controllers\MemberController;
use App\Controllers\MoneyController;
use App\Controllers\PasswordController;
use App\Controllers\PaymentController;
use App\Controllers\PlanController;
use App\Controllers\PortalController;
use App\Controllers\PresenceController;
use App\Controllers\PushController;
use App\Controllers\ReminderController;
use App\Controllers\RequestController;
use App\Controllers\SettingsController;
use App\Controllers\SiteController;
use App\Controllers\StaffController;

// ── Public ──
$router->get('/', [HomeController::class, 'index']);
$router->get('/privacy', [SiteController::class, 'privacy']);
$router->get('/terms', [SiteController::class, 'terms']);
$router->get('/robots.txt', [SiteController::class, 'robots']);
$router->get('/join/{code}', [JoinController::class, 'show']);
$router->post('/join/{code}', [JoinController::class, 'submit']);
$router->get('/join/{code}/done', [JoinController::class, 'done']);
$router->post('/join/{code}/push/{action}', [PushController::class, 'joiner']);

// The gym's own small website, the screen in the gym, and the sticker on each machine
$router->get('/g/{slug}', [SiteController::class, 'show']);
$router->get('/g/{slug}/image/{which}', [SiteController::class, 'image']);
$router->post('/g/{slug}/ask', [SiteController::class, 'enquiry']);
$router->get('/tv/{gym}/{key}', [SiteController::class, 'tv']);
$router->get('/tv/{gym}/{key}/live', [SiteController::class, 'tvJson']);
$router->get('/fix/{code}', [SiteController::class, 'fault']);
$router->post('/fix/{code}', [SiteController::class, 'reportFault']);

// A member's own page, opened from WhatsApp or a notification (the token is the key)
$router->get('/m/{token}', [PortalController::class, 'show']);
$router->get('/m/{token}/photo', [PortalController::class, 'photo']);
$router->get('/m/{token}/manifest.json', [PortalController::class, 'manifest']);
$router->post('/m/{token}/amount', [PortalController::class, 'amount']);
$router->post('/m/{token}/paid', [PortalController::class, 'claim']);
$router->get('/m/{token}/status', [PortalController::class, 'status']);
$router->get('/m/{token}/details', [PortalController::class, 'detailsForm']);
$router->post('/m/{token}/details', [PortalController::class, 'saveDetails']);
$router->post('/m/{token}/book', [PortalController::class, 'book']);
$router->post('/m/{token}/push/{action}', [PushController::class, 'member']);

// Called by machines: the gym's phone (bank alerts), the attendance program on the desk computer,
// and any page or uptime monitor (keeps reminders moving)
$router->post('/hook/pay/{gym}/{secret}', [AutomationController::class, 'bankAlert'], ['nocsrf']);
$router->post('/hook/wifi/{gym}/{key}', [PresenceController::class, 'report'], ['nocsrf']);
$router->get('/pulse', [ReminderController::class, 'pulse']);

// Choosing a password from a one-time link (works whether or not someone is signed in)
$router->get('/reset/{token}', [PasswordController::class, 'resetForm']);
$router->post('/reset/{token}', [PasswordController::class, 'reset']);

$router->group(['guest'], function ($r) {
    $r->get('/forgot', [PasswordController::class, 'forgotForm']);
    $r->post('/forgot', [PasswordController::class, 'forgot']);
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
    $r->get('/signup', [AuthController::class, 'showSignup']);
    $r->post('/signup', [AuthController::class, 'signup']);
});
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);
$router->get('/account', [PasswordController::class, 'accountForm'], ['auth']);
$router->post('/account', [PasswordController::class, 'change'], ['auth']);

// ── Gym app (every route is limited to the signed-in user's gym) ──
$router->group(['gym'], function ($r) {
    $r->get('/dashboard', [DashboardController::class, 'index'], ['can:dashboard']);
    $r->get('/overview', [DashboardController::class, 'overview'], ['can:reports.view']);
    $r->get('/more', [DeskController::class, 'more'], ['can:dashboard']);
    $r->get('/live', [PresenceController::class, 'live'], ['can:dashboard']);
    $r->post('/quick', [DeskController::class, 'quick'], ['can:members.view']);

    // Members
    $r->get('/members', [MemberController::class, 'index'], ['can:members.view']);
    $r->get('/members/search', [MemberController::class, 'search'], ['can:members.view']);
    $r->get('/members/new', [MemberController::class, 'create'], ['can:members.manage']);
    $r->post('/members', [MemberController::class, 'store'], ['can:members.manage']);
    $r->get('/members/import', [ImportController::class, 'form'], ['can:members.remove']);
    $r->post('/members/import', [ImportController::class, 'check'], ['can:members.remove']);
    $r->post('/members/import/save', [ImportController::class, 'save'], ['can:members.remove']);
    $r->get('/members/{id}', [MemberController::class, 'show'], ['can:members.view']);
    $r->get('/members/{id}/edit', [MemberController::class, 'edit'], ['can:members.manage']);
    $r->post('/members/{id}', [MemberController::class, 'update'], ['can:members.manage']);
    $r->post('/members/{id}/remove', [MemberController::class, 'remove'], ['can:members.remove']);
    $r->post('/members/{id}/restore', [MemberController::class, 'restore'], ['can:members.remove']);
    $r->post('/members/{id}/checkin', [MemberController::class, 'checkin'], ['can:members.view']);
    $r->post('/members/{id}/notes', [AdjustController::class, 'notes'], ['can:members.view']);
    $r->post('/members/{id}/reminded', [AdjustController::class, 'reminded'], ['can:reminders.send']);
    $r->post('/members/{id}/pay-by', [AdjustController::class, 'payBy'], ['can:payments.collect']);
    $r->post('/members/{id}/days', [AdjustController::class, 'days'], ['can:members.adjust']);
    $r->post('/members/{id}/pause', [AdjustController::class, 'pause'], ['can:members.adjust']);
    $r->post('/members/{id}/resume', [AdjustController::class, 'resume'], ['can:members.adjust']);
    $r->post('/members/{id}/transfer', [AdjustController::class, 'transfer'], ['can:members.adjust']);
    $r->post('/members/{id}/new-link', [AdjustController::class, 'newLink'], ['can:members.manage']);
    $r->post('/members/{id}/coach', [DeskController::class, 'giveCoach'], ['can:coach.manage']);
    $r->post('/memberships/{id}/correct', [AdjustController::class, 'correct'], ['can:payments.void']);
    $r->get('/members/{id}/renew', [PaymentController::class, 'renewForm'], ['can:payments.collect']);
    $r->post('/members/{id}/renew', [PaymentController::class, 'renew'], ['can:payments.collect']);
    $r->post('/members/{id}/collect', [PaymentController::class, 'collect'], ['can:payments.collect']);
    $r->get('/media/members/{id}/photo', [MemberController::class, 'photo'], ['can:members.view']);

    $r->get('/requests', [RequestController::class, 'index'], ['can:requests.manage']);
    $r->post('/requests/{id}/approve', [RequestController::class, 'approve'], ['can:requests.manage']);
    $r->post('/requests/{id}/reject', [RequestController::class, 'reject'], ['can:requests.manage']);
    $r->get('/media/requests/{id}/photo', [RequestController::class, 'photo'], ['can:requests.manage']);

    $r->get('/enquiries', [DeskController::class, 'enquiries'], ['can:requests.manage']);
    $r->post('/enquiries', [DeskController::class, 'saveEnquiry'], ['can:requests.manage']);
    $r->post('/enquiries/{id}', [DeskController::class, 'updateEnquiry'], ['can:requests.manage']);

    // Money
    $r->get('/payments', [PaymentController::class, 'index'], ['can:payments.collect']);
    $r->get('/payments/{id}/receipt', [PaymentController::class, 'receipt'], ['can:payments.collect']);
    $r->post('/payments/{id}/void', [PaymentController::class, 'void'], ['can:payments.void']);
    $r->post('/claims/{id}/confirm', [ClaimController::class, 'confirm'], ['can:payments.collect']);
    $r->post('/claims/{id}/reject', [ClaimController::class, 'reject'], ['can:payments.collect']);
    $r->get('/expenses', [MoneyController::class, 'expenses'], ['can:expenses.manage']);
    $r->post('/expenses', [MoneyController::class, 'addExpense'], ['can:expenses.manage']);
    $r->post('/expenses/{id}/void', [MoneyController::class, 'voidExpense'], ['can:expenses.manage']);
    $r->get('/closing', [MoneyController::class, 'closing'], ['can:payments.collect']);
    $r->post('/closing', [MoneyController::class, 'saveClosing'], ['can:payments.collect']);
    $r->get('/shop', [MoneyController::class, 'shop'], ['can:payments.collect']);
    $r->post('/shop/sell', [MoneyController::class, 'sell'], ['can:payments.collect']);
    $r->post('/shop/product', [MoneyController::class, 'saveProduct'], ['can:expenses.manage']);
    $r->post('/shop/{id}/void', [MoneyController::class, 'voidSale'], ['can:payments.void']);
    $r->get('/reports', [MoneyController::class, 'report'], ['can:reports.view']);
    $r->get('/reports/excel', [MoneyController::class, 'reportExcel'], ['can:reports.view']);
    $r->get('/backup', [MoneyController::class, 'backup'], ['can:settings.manage']);
    $r->get('/backup/{day}', [MoneyController::class, 'backupFile'], ['can:settings.manage']);

    // Messages
    $r->get('/reminders', [ReminderController::class, 'index'], ['can:reminders.send']);
    $r->get('/reminders/tick', [ReminderController::class, 'tick']);
    $r->post('/reminders/{id}/sent', [ReminderController::class, 'sent'], ['can:reminders.send']);
    $r->post('/reminders/{id}/skip', [ReminderController::class, 'skip'], ['can:reminders.send']);
    $r->get('/posters', [DeskController::class, 'posters'], ['can:reminders.send']);
    $r->post('/push/{action}', [PushController::class, 'staff']);

    // The gym
    $r->get('/plans', [PlanController::class, 'index'], ['can:plans.manage']);
    $r->post('/plans', [PlanController::class, 'store'], ['can:plans.manage']);
    $r->post('/plans/{id}', [PlanController::class, 'update'], ['can:plans.manage']);
    $r->post('/plans/{id}/toggle', [PlanController::class, 'toggle'], ['can:plans.manage']);
    $r->get('/offers', [DeskController::class, 'offers'], ['can:plans.manage']);
    $r->post('/offers', [DeskController::class, 'saveOffer'], ['can:plans.manage']);
    $r->post('/offers/rules', [DeskController::class, 'offerRules'], ['can:settings.manage']);
    $r->post('/offers/{id}/toggle', [DeskController::class, 'toggleOffer'], ['can:plans.manage']);
    $r->get('/holidays', [DeskController::class, 'holidays'], ['can:members.adjust']);
    $r->post('/holidays', [DeskController::class, 'saveHoliday'], ['can:members.adjust']);
    $r->post('/holidays/{id}/undo', [DeskController::class, 'undoHoliday'], ['can:members.adjust']);
    $r->get('/classes', [DeskController::class, 'classes'], ['can:coach.manage']);
    $r->post('/classes', [DeskController::class, 'saveClass'], ['can:coach.manage']);
    $r->post('/classes/{id}/remove', [DeskController::class, 'removeClass'], ['can:coach.manage']);
    $r->get('/lockers', [DeskController::class, 'lockers'], ['can:members.manage']);
    $r->post('/lockers', [DeskController::class, 'saveLockers'], ['can:members.manage']);
    $r->get('/machines', [DeskController::class, 'machines'], ['can:dashboard']);
    $r->post('/machines', [DeskController::class, 'saveMachine'], ['can:dashboard']);
    $r->get('/machines/stickers', [DeskController::class, 'stickers'], ['can:dashboard']);
    $r->get('/coach', [DeskController::class, 'coach'], ['can:coach.manage']);
    $r->post('/coach', [DeskController::class, 'saveCoach'], ['can:coach.manage']);
    $r->get('/activity', [DeskController::class, 'activity'], ['can:reports.view']);

    $r->get('/website', [SiteController::class, 'editForm'], ['can:settings.manage']);
    $r->post('/website', [SiteController::class, 'save'], ['can:settings.manage']);

    $r->get('/settings', [SettingsController::class, 'index'], ['can:settings.manage']);
    $r->get('/settings/reminders', [SettingsController::class, 'reminders'], ['can:settings.manage']);
    $r->post('/settings/reminders', [SettingsController::class, 'saveReminders'], ['can:settings.manage']);
    $r->post('/settings', [SettingsController::class, 'update'], ['can:settings.manage']);
    $r->get('/settings/join', [SettingsController::class, 'join'], ['can:settings.manage']);
    $r->get('/settings/join/poster', [SettingsController::class, 'poster'], ['can:settings.manage']);
    $r->get('/settings/automation', [AutomationController::class, 'index'], ['can:settings.manage']);
    $r->post('/settings/automation', [AutomationController::class, 'update'], ['can:settings.manage']);
    $r->post('/settings/automation/address', [AutomationController::class, 'renewAlertUrl'], ['can:settings.manage']);
    $r->get('/settings/wifi', [PresenceController::class, 'index'], ['can:settings.manage']);
    $r->get('/settings/wifi/download', [PresenceController::class, 'download'], ['can:settings.manage']);
    $r->post('/settings/wifi/key', [PresenceController::class, 'renewKey'], ['can:settings.manage']);

    $r->get('/staff', [StaffController::class, 'index'], ['can:staff.manage']);
    $r->post('/staff', [StaffController::class, 'store'], ['can:staff.manage']);
    $r->post('/staff/{id}', [StaffController::class, 'update'], ['can:staff.manage']);
    $r->post('/staff/{id}/link', [StaffController::class, 'link'], ['can:staff.manage']);
    $r->post('/staff/{id}/toggle', [StaffController::class, 'toggle'], ['can:staff.manage']);

    $r->get('/billing', [BillingController::class, 'index'], ['can:settings.manage']);
});

// ── Platform admin (you) ──
$router->group(['admin'], function ($r) {
    $r->get('/admin', [AdminGyms::class, 'index']);
    $r->get('/admin/gyms/{id}', [AdminGyms::class, 'show']);
    $r->post('/admin/gyms/{id}/payment', [AdminGyms::class, 'recordPayment']);
    $r->post('/admin/payments/{id}/void', [AdminGyms::class, 'voidPayment']);
    $r->post('/admin/gyms/{id}/status', [AdminGyms::class, 'updateStatus']);
    $r->post('/admin/gyms/{id}/login-link', [AdminGyms::class, 'loginLink']);
});
