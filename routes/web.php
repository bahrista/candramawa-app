<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgencyController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BrandDigitalAssetController;
use App\Http\Controllers\BrandKnowledgeController;
use App\Http\Controllers\ContentTypeSettingsController;
use App\Http\Controllers\BrandPillarController;
use App\Http\Controllers\BrandProductController;
use App\Http\Controllers\ContentIdeaController;
use App\Http\Controllers\ContentMediaController;
use App\Http\Controllers\ContentPlanController;
use App\Http\Controllers\PublicShareController;
use App\Http\Controllers\EditorImageController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StrategyDeckController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserAppearanceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public, read-only view of a content plan: no account needed.
Route::get('/s/{token}', [PublicShareController::class, 'show'])->middleware('throttle:120,1')->name('share.show');
Route::get('/s/{token}/media/{name}', [PublicShareController::class, 'media'])->middleware('throttle:300,1')->name('share.media');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    // A loose limit per IP address; the real brute-force protection is per username inside the controller.
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:120,1');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::get('/branding/logo', [SettingsController::class, 'logo'])->name('branding.logo');

Route::middleware(['auth', 'active', 'password.changed', 'two-factor.required'])->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/appearance', [UserAppearanceController::class, 'show'])->name('profile.appearance.show');
    Route::put('/profile/appearance', [UserAppearanceController::class, 'update'])->name('profile.appearance.update');
    Route::post('/profile/appearance/background', [UserAppearanceController::class, 'storeBackground'])->name('profile.appearance.background.store');
    Route::delete('/profile/appearance/background', [UserAppearanceController::class, 'destroyBackground'])->name('profile.appearance.background.destroy');
    Route::post('/profile/appearance/reset', [UserAppearanceController::class, 'reset'])->name('profile.appearance.reset');
    Route::get('/profile/appearance/background', [UserAppearanceController::class, 'background'])->name('profile.appearance.background.show');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/avatar', [ProfileController::class, 'storeAvatar'])->name('profile.avatar.store');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'enable'])->name('profile.two-factor.enable');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('profile.two-factor.confirm');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerate'])->name('profile.two-factor.codes');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('profile.two-factor.disable');
    Route::post('/profile/sessions/others', [ProfileController::class, 'logoutOtherSessions'])->name('profile.sessions.others');

    Route::get('/avatars/{user}', [AvatarController::class, 'show'])->name('avatars.show');

    // Pictures inside the text editor
    Route::post('/editor-images', [EditorImageController::class, 'store'])->middleware('throttle:30,1')->name('editor-images.store');
    Route::post('/content-media', [ContentMediaController::class, 'store'])->middleware('throttle:30,1')->name('content-media.store');
    Route::get('/content-media', [ContentMediaController::class, 'index'])->name('content-media.index');
    Route::delete('/content-media/{mediaFile}', [ContentMediaController::class, 'destroy'])->whereNumber('mediaFile')->name('content-media.destroy');
    Route::get('/content-media/{name}', [ContentMediaController::class, 'show'])->name('content-media.show');
    Route::get('/editor-images/{name}', [EditorImageController::class, 'show'])->name('editor-images.show');

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/content', [ReportController::class, 'content'])->name('content');
        Route::get('/team', [ReportController::class, 'team'])->name('team');
    });

    Route::post('/workspace', [WorkspaceController::class, 'update'])->name('workspace.update');

    Route::middleware('superadmin')->prefix('agencies')->name('agencies.')->group(function () {
        Route::get('/', [AgencyController::class, 'index'])->name('index');
        Route::get('/create', [AgencyController::class, 'create'])->name('create');
        Route::post('/', [AgencyController::class, 'store'])->name('store');
        Route::get('/{agency}/edit', [AgencyController::class, 'edit'])->name('edit');
        Route::put('/{agency}', [AgencyController::class, 'update'])->name('update');
        Route::put('/{agency}/profile', [AgencyController::class, 'updateProfile'])->whereNumber('agency')->name('profile.update');
        Route::put('/{agency}/members', [AgencyController::class, 'updateMembers'])->whereNumber('agency')->name('members.update');
        Route::post('/{agency}/brands', [AgencyController::class, 'attachBrand'])->whereNumber('agency')->name('brands.attach');
        Route::delete('/{agency}', [AgencyController::class, 'destroy'])->name('destroy');
    });

    Route::get('/agencies/{agency}', [AgencyController::class, 'show'])->whereNumber('agency')->name('agencies.show');
    Route::get('/agencies/{agency}/logo', [AgencyController::class, 'logo'])->whereNumber('agency')->name('agencies.logo');

    Route::prefix('brands')->name('brands.')->group(function () {
        Route::get('/', [BrandController::class, 'index'])->name('index');
        Route::get('/create', [BrandController::class, 'create'])->middleware('superadmin')->name('create');
        Route::get('/deleted', [BrandController::class, 'deleted'])->name('deleted');
        Route::post('/{id}/restore', [BrandController::class, 'restore'])->whereNumber('id')->name('restore');
        Route::delete('/{id}/permanent', [BrandController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');
        Route::post('/', [BrandController::class, 'store'])->middleware('superadmin')->name('store');
        Route::get('/{brand}', [BrandController::class, 'show'])->name('show');
        Route::get('/{brand}/edit', [BrandController::class, 'edit'])->name('edit');
        Route::put('/{brand}', [BrandController::class, 'update'])->name('update');
        Route::delete('/{brand}', [BrandController::class, 'destroy'])->name('destroy');
        Route::get('/{brand}/logo', [BrandController::class, 'logo'])->name('logo');
        Route::put('/{brand}/storage', [BrandController::class, 'updateStorage'])->name('storage.update');
        Route::post('/{brand}/storage/test', [BrandController::class, 'testStorage'])->name('storage.test');
        Route::put('/{brand}/team', [BrandController::class, 'updateTeam'])->name('team.update');

        // Everything below belongs to one brand; scoped bindings return 404 for another brand's entry.
        Route::scopeBindings()->group(function () {
            Route::post('/{brand}/assets', [BrandDigitalAssetController::class, 'store'])->name('assets.store');
            Route::put('/{brand}/assets/{digitalAsset}', [BrandDigitalAssetController::class, 'update'])->name('assets.update');
            Route::delete('/{brand}/assets/{digitalAsset}', [BrandDigitalAssetController::class, 'destroy'])->name('assets.destroy');
            Route::post('/{brand}/pillars', [BrandPillarController::class, 'store'])->name('pillars.store');
            Route::put('/{brand}/pillars/{pillar}', [BrandPillarController::class, 'update'])->name('pillars.update');
            Route::patch('/{brand}/pillars/{pillar}/archive', [BrandPillarController::class, 'archive'])->name('pillars.archive');
            Route::delete('/{brand}/pillars/{pillar}', [BrandPillarController::class, 'destroy'])->name('pillars.destroy');

            Route::get('/{brand}/knowledge/create', [BrandKnowledgeController::class, 'create'])->name('knowledge.create');
            Route::post('/{brand}/knowledge', [BrandKnowledgeController::class, 'store'])->name('knowledge.store');
            Route::get('/{brand}/knowledge/{knowledgeItem}', [BrandKnowledgeController::class, 'show'])->name('knowledge.show');
            Route::get('/{brand}/knowledge/{knowledgeItem}/edit', [BrandKnowledgeController::class, 'edit'])->name('knowledge.edit');
            Route::put('/{brand}/knowledge/{knowledgeItem}', [BrandKnowledgeController::class, 'update'])->name('knowledge.update');
            Route::delete('/{brand}/knowledge/{knowledgeItem}', [BrandKnowledgeController::class, 'destroy'])->name('knowledge.destroy');

            Route::get('/{brand}/products/create', [BrandProductController::class, 'create'])->name('products.create');
            Route::post('/{brand}/products', [BrandProductController::class, 'store'])->name('products.store');
            Route::get('/{brand}/products/{product}', [BrandProductController::class, 'show'])->name('products.show');
            Route::get('/{brand}/products/{product}/edit', [BrandProductController::class, 'edit'])->name('products.edit');
            Route::put('/{brand}/products/{product}', [BrandProductController::class, 'update'])->name('products.update');
            Route::get('/{brand}/products/{product}/photo', [BrandProductController::class, 'photo'])->name('products.photo');
            Route::delete('/{brand}/products/{product}', [BrandProductController::class, 'destroy'])->name('products.destroy');
        });
    });

    Route::middleware('superadmin')->prefix('strategy-decks')->name('strategy-decks.')->group(function () {
        Route::get('/', [StrategyDeckController::class, 'index'])->name('index');
        Route::get('/create', [StrategyDeckController::class, 'create'])->name('create');
        Route::post('/', [StrategyDeckController::class, 'store'])->name('store');
        Route::post('/promote', [StrategyDeckController::class, 'promote'])->name('promote');
        Route::get('/{strategyDeck}', [StrategyDeckController::class, 'show'])->name('show');
        Route::get('/{strategyDeck}/present', [StrategyDeckController::class, 'present'])->name('present');
        Route::put('/{strategyDeck}', [StrategyDeckController::class, 'update'])->name('update');
        Route::post('/{strategyDeck}/duplicate', [StrategyDeckController::class, 'duplicate'])->name('duplicate');
        Route::delete('/{strategyDeck}', [StrategyDeckController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('superadmin')->prefix('ideas')->name('ideas.')->group(function () {
        Route::get('/', [ContentIdeaController::class, 'index'])->name('index');
        Route::get('/create', [ContentIdeaController::class, 'create'])->name('create');
        Route::post('/', [ContentIdeaController::class, 'store'])->name('store');
        Route::get('/{contentIdea}', [ContentIdeaController::class, 'show'])->name('show');
        Route::put('/{contentIdea}', [ContentIdeaController::class, 'update'])->name('update');
        Route::post('/{contentIdea}/convert', [ContentIdeaController::class, 'convertToContentPlan'])->name('convert');
        Route::delete('/{contentIdea}', [ContentIdeaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('content-plans')->name('content-plans.')->group(function () {
        Route::get('/', [ContentPlanController::class, 'index'])->name('index');
        Route::get('/create', [ContentPlanController::class, 'create'])->name('create');
        Route::post('/', [ContentPlanController::class, 'store'])->name('store');
        Route::get('/{contentPlan}', [ContentPlanController::class, 'show'])->name('show');
        Route::put('/{contentPlan}', [ContentPlanController::class, 'update'])->name('update');
        Route::post('/{contentPlan}/public-link', [PublicShareController::class, 'enable'])->name('public-link.enable');
        Route::delete('/{contentPlan}/public-link', [PublicShareController::class, 'disable'])->name('public-link.disable');
        Route::post('/{contentPlan}/approve', [ContentPlanController::class, 'approve'])->name('approve');
        Route::post('/{contentPlan}/publish', [ContentPlanController::class, 'publish'])->name('publish');
        Route::put('/{contentPlan}/published-links', [ContentPlanController::class, 'publishedLinks'])->name('published-links');
        Route::post('/{contentPlan}/unpublish', [ContentPlanController::class, 'unpublish'])->name('unpublish');
        Route::post('/{contentPlan}/revision', [ContentPlanController::class, 'requestRevision'])->name('revision');
        Route::post('/{contentPlan}/comments', [ContentPlanController::class, 'comment'])->name('comment');
        Route::delete('/{contentPlan}', [ContentPlanController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');

        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('/general', [SettingsController::class, 'general'])->name('general');
            Route::post('/general', [SettingsController::class, 'updateGeneral'])->name('general.update');
            Route::get('/media', [SettingsController::class, 'media'])->name('media');
            Route::put('/media', [SettingsController::class, 'updateMedia'])->name('media.update');
            Route::post('/media/test', [SettingsController::class, 'testMedia'])->middleware('throttle:5,1')->name('media.test');
            Route::get('/content-types', [ContentTypeSettingsController::class, 'index'])->name('content-types');
            Route::post('/content-types', [ContentTypeSettingsController::class, 'store'])->name('content-types.store');
            Route::put('/content-types/{type}', [ContentTypeSettingsController::class, 'update'])->name('content-types.update');
            Route::delete('/content-types/{type}', [ContentTypeSettingsController::class, 'destroy'])->name('content-types.destroy');
            Route::get('/email', [SettingsController::class, 'email'])->name('email');
            Route::put('/email', [SettingsController::class, 'updateEmail'])->name('email.update');
            Route::post('/email/test', [SettingsController::class, 'testEmail'])->middleware('throttle:5,1')->name('email.test');
        });

        Route::get('/activity', [ActivityLogController::class, 'index'])->middleware('permission:activity.view')->name('activity');

        Route::middleware('superadmin')->prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        });
    });

    Route::middleware('permission:users.manage')->prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::put('/{user}/password', [UserController::class, 'updatePassword'])->name('password');
        Route::delete('/{user}/two-factor', [TwoFactorController::class, 'reset'])->name('two-factor.reset');
        Route::patch('/{user}/approve', [UserController::class, 'approve'])->name('approve');
        Route::delete('/{user}/reject', [UserController::class, 'reject'])->name('reject');
        Route::patch('/{user}/active', [UserController::class, 'toggleActive'])->name('active');
    });
});
