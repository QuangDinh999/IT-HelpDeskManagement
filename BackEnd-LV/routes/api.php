<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\KnowledgeDocumentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketDiscussionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[1-9][0-9]{0,17}');

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');

    Route::middleware('jwt')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('logout-all', [AuthController::class, 'logoutAll']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('change-password', [AuthController::class, 'changePassword']);
    });
});

Route::middleware('jwt')->group(function () {
    Route::post('assistant/answers', [AssistantController::class, 'answer'])->middleware('throttle:15,1');
    Route::get('knowledge/articles/{id}', [AssistantController::class, 'article']);
    Route::get('categories', [CategoryController::class, 'index']);

    Route::get('tickets', [TicketController::class, 'index']);
    Route::get('tickets/comment-updates', [TicketDiscussionController::class, 'commentUpdates']);
    Route::post('tickets', [TicketController::class, 'store']);
    Route::get('tickets/{id}', [TicketController::class, 'show']);
    Route::get('tickets/{id}/assignees', [TicketController::class, 'assignees']);
    Route::patch('tickets/{id}', [TicketController::class, 'update']);
    Route::patch('tickets/{id}/assignee', [TicketController::class, 'assign']);
    Route::patch('tickets/{id}/status', [TicketController::class, 'status']);
    Route::get('tickets/{id}/comments', [TicketDiscussionController::class, 'comments']);
    Route::post('tickets/{id}/comments', [TicketDiscussionController::class, 'storeComment']);
    Route::get('tickets/{id}/history', [TicketDiscussionController::class, 'history']);

    Route::middleware('admin')->group(function () {
        Route::get('admin/knowledge/documents', [KnowledgeDocumentController::class, 'index']);
        Route::post('admin/knowledge/documents', [KnowledgeDocumentController::class, 'upload'])->middleware('throttle:10,1');
        Route::get('admin/knowledge/documents/{id}', [KnowledgeDocumentController::class, 'show']);
        Route::patch('admin/knowledge/documents/{id}/draft', [KnowledgeDocumentController::class, 'update']);
        Route::post('admin/knowledge/documents/{id}/approve', [KnowledgeDocumentController::class, 'approve'])->middleware('throttle:10,1');
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{id}', [UserController::class, 'show']);
        Route::patch('users/{id}', [UserController::class, 'update']);
        Route::patch('users/{id}/status', [UserController::class, 'status']);
        Route::put('users/{id}/roles', [UserController::class, 'replaceRoles']);
        Route::get('roles', [UserController::class, 'roles']);

        Route::get('departments', [DepartmentController::class, 'index']);
        Route::post('departments', [DepartmentController::class, 'store']);
        Route::get('departments/{id}', [DepartmentController::class, 'show']);
        Route::patch('departments/{id}', [DepartmentController::class, 'update']);
        Route::post('categories', [CategoryController::class, 'store']);
    });
});
