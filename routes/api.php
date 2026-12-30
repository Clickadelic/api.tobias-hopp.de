<?php

use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackgroundImageController;
use App\Http\Controllers\Api\BoardController;
use App\Http\Controllers\Api\BoardListController;
use App\Http\Controllers\Api\CardController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ContactSubmissionController;
use App\Http\Controllers\Api\DashboardSettingsController;
use App\Http\Controllers\Api\MonitorController;
use App\Http\Controllers\Api\PendingEmailController;
use App\Http\Controllers\Api\PinnedBoardController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProfileImageController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\TeamInvitationController;
use App\Http\Controllers\Api\TeamMemberController;
use App\Http\Controllers\Api\TobyChatController;
use App\Http\Controllers\Api\WorkspaceController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::prefix('auth')->group(function () {
    Route::get('registration', [DashboardSettingsController::class, 'show']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
    Route::post('email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware(['auth:sanctum', 'throttle:6,1']);

    Route::middleware(['auth:sanctum', 'verified'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('logout-all', [AuthController::class, 'logoutAll']);
    });
});

Route::prefix('v1')->group(function () {

    // Public
    Route::post('track', [AnalyticsController::class, 'store'])->middleware('throttle:120,1');
    Route::get('profile-images/{media}', [ProfileImageController::class, 'show'])->name('profile-images.show');
    Route::post('contact-submissions', [ContactSubmissionController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::post('toby/chat', [TobyChatController::class, 'store'])
        ->middleware('throttle:toby');

    Route::middleware('throttle:60,1')->group(function () {
        Route::get('unsplash/image/general', [BackgroundImageController::class, 'general']);
        Route::get('unsplash/image/seasonal', [BackgroundImageController::class, 'seasonal']);
        Route::get('unsplash/image/dashboard', [BackgroundImageController::class, 'dashboard']);
        Route::get('quotes/{handle}', [QuoteController::class, 'publicIndex']);
        Route::get('quotes/{handle}/random', [QuoteController::class, 'random']);
    });

    // Authenticated
    Route::middleware(['auth:sanctum', 'verified'])->group(function () {

        Route::get('me', function (Request $request) {
            return response()->json((new UserResource($request->user()->load('profileImage')))->resolve($request));
        });

        Route::post('me/profile-image', [ProfileImageController::class, 'store']);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::post('me/email-change', [PendingEmailController::class, 'store'])->middleware('throttle:6,1');
        Route::get('monitor/nextcloud', [MonitorController::class, 'status']);
        Route::get('me/quote-handle', [QuoteController::class, 'handle']);
        Route::put('me/quote-handle', [QuoteController::class, 'updateHandle']);
        Route::apiResource('me/quotes', QuoteController::class);

        // Teams
        Route::apiResource('teams', TeamController::class)->except(['show']);
        Route::get('teams/{team:slug}', [TeamController::class, 'show']);

        // Route::get('teams/{team}/invitations', [TeamInvitationController::class, 'index']);
        Route::get('teams/{team:slug}/invitations', [TeamInvitationController::class, 'index']);
        Route::post('teams/{team:slug}/invitations', [TeamInvitationController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('teams/{team:slug}/invitations/{invitation}', [TeamInvitationController::class, 'destroy']);

        Route::post('teams/{team}/transfer-ownership', [TeamMemberController::class, 'transferOwnership']);
        Route::patch('teams/{team}/members/{user}', [TeamMemberController::class, 'update']);
        Route::delete('teams/{team}/members/{user}', [TeamMemberController::class, 'destroy']);

        Route::post('team-invitations/accept', [TeamInvitationController::class, 'accept'])
            ->middleware('throttle:10,1');

        // Workspaces
        Route::get('boards', [PinnedBoardController::class, 'index']);
        Route::get('me/pinned-board', [PinnedBoardController::class, 'show']);
        Route::put('me/pinned-board', [PinnedBoardController::class, 'update']);
        Route::get('workspaces/{workspace:slug}/boards', [BoardController::class, 'index']);
        Route::post('workspaces/{workspace:slug}/boards', [BoardController::class, 'store']);
        Route::get('workspaces/{workspace:slug}/boards/{board}', [BoardController::class, 'show'])->scopeBindings();
        Route::apiResource('workspaces', WorkspaceController::class);

        Route::match(['put', 'patch'], 'boards/{board}', [BoardController::class, 'update']);
        Route::delete('boards/{board}', [BoardController::class, 'destroy']);

        Route::post('boards/{board}/lists', [BoardListController::class, 'store']);
        Route::post('boards/{board}/lists/reorder', [BoardListController::class, 'reorder']);
        Route::match(['put', 'patch'], 'board-lists/{boardList}', [BoardListController::class, 'update']);
        Route::delete('board-lists/{boardList}', [BoardListController::class, 'destroy']);

        Route::post('board-lists/{boardList}/cards', [CardController::class, 'store']);
        Route::post('cards/{card}/move', [CardController::class, 'move']);
        Route::match(['put', 'patch'], 'cards/{card}', [CardController::class, 'update']);
        Route::delete('cards/{card}', [CardController::class, 'destroy']);

        // Admin
        Route::middleware('role:admin')->group(function () {
            Route::get('analytics', [AnalyticsController::class, 'index']);
            Route::get('dashboard-settings/registration', [DashboardSettingsController::class, 'show']);
            Route::patch('dashboard-settings/registration', [DashboardSettingsController::class, 'update']);
            Route::get('dashboard-settings/unsplash-collections', [DashboardSettingsController::class, 'showUnsplashCollections']);
            Route::patch('dashboard-settings/unsplash-collections', [DashboardSettingsController::class, 'updateUnsplashCollections']);
            Route::apiResource('contact-submissions', ContactSubmissionController::class)
                ->except(['store']);

            Route::apiResource('categories', CategoryController::class);

            Route::post('users', [AdminUserController::class, 'store']);
            Route::get('users', [AdminUserController::class, 'index']);
            Route::patch('users/{user}/role', [AdminUserController::class, 'updateRole']);
            Route::delete('users/{user}', [AdminUserController::class, 'destroy']);
        });
    });
});
