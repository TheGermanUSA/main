<?php

declare(strict_types=1);

use App\Http\AcquisitionController;
use App\Http\AdminController;
use App\Http\AuthController;
use App\Http\CustomerController;
use App\Http\DashboardController;
use App\Http\FinanceController;
use App\Http\KpiController;
use App\Http\MeetingController;
use App\Http\PeopleController;
use App\Http\ReportController;
use App\Http\RockController;
use App\Http\SalesController;
use App\Http\ServiceController;
use App\Http\StrategyController;
use App\Http\WorkController;

/** @var App\Core\Router $router */

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/mfa', [AuthController::class, 'showMfa']);
$router->post('/mfa', [AuthController::class, 'verifyMfa']);
$router->get('/account/security', [AuthController::class, 'security']);
$router->post('/account/security', [AuthController::class, 'enroll']);

$router->get('/', [DashboardController::class, 'home']);
$router->get('/dashboard', [DashboardController::class, 'home']);

$router->get('/kpis', [KpiController::class, 'index']);
$router->get('/kpis/new', [KpiController::class, 'createForm']);
$router->post('/kpis', [KpiController::class, 'store']);
$router->get('/kpis/export.csv', [KpiController::class, 'exportCsv']);
$router->get('/kpis/export.xlsx', [KpiController::class, 'exportXlsx']);
$router->get('/kpis/{id}', [KpiController::class, 'show']);
$router->post('/kpis/{id}/measurements', [KpiController::class, 'measure']);
$router->post('/kpis/{id}/comments', [KpiController::class, 'comment']);
$router->post('/kpis/{id}/deactivate', [KpiController::class, 'deactivate']);

$router->get('/finance', [FinanceController::class, 'index']);
$router->post('/finance', [FinanceController::class, 'save']);

$router->get('/sales', [SalesController::class, 'index']);
$router->post('/sales/deals', [SalesController::class, 'storeDeal']);
$router->post('/sales/deals/{id}', [SalesController::class, 'updateDeal']);
$router->post('/sales/actuals', [SalesController::class, 'actual']);

$router->get('/customers', [CustomerController::class, 'index']);
$router->post('/customers', [CustomerController::class, 'store']);
$router->post('/customers/actuals', [CustomerController::class, 'actual']);
$router->post('/customers/{id}', [CustomerController::class, 'update']);

$router->get('/service', [ServiceController::class, 'index']);
$router->post('/service/entry', [ServiceController::class, 'entry']);

$router->get('/people', [PeopleController::class, 'index']);
$router->post('/people/entry', [PeopleController::class, 'entry']);

$router->get('/rocks', [RockController::class, 'index']);
$router->post('/rocks', [RockController::class, 'store']);
$router->get('/rocks/{id}', [RockController::class, 'show']);
$router->post('/rocks/{id}', [RockController::class, 'update']);
$router->post('/rocks/{id}/milestones', [RockController::class, 'milestone']);
$router->post('/milestones/{id}', [RockController::class, 'toggleMilestone']);

$router->get('/meetings', [MeetingController::class, 'index']);
$router->post('/meetings', [MeetingController::class, 'store']);
$router->get('/meetings/{id}', [MeetingController::class, 'show']);
$router->post('/meetings/{id}', [MeetingController::class, 'update']);

$router->get('/work', [WorkController::class, 'index']);
$router->post('/issues', [WorkController::class, 'storeIssue']);
$router->post('/issues/{id}', [WorkController::class, 'updateIssue']);
$router->post('/todos', [WorkController::class, 'storeTodo']);
$router->post('/todos/{id}', [WorkController::class, 'updateTodo']);

$router->get('/acquisitions', [AcquisitionController::class, 'index']);
$router->post('/acquisitions', [AcquisitionController::class, 'store']);
$router->get('/acquisitions/{id}', [AcquisitionController::class, 'show']);
$router->post('/acquisitions/{id}', [AcquisitionController::class, 'update']);
$router->post('/acquisitions/{id}/milestones', [AcquisitionController::class, 'milestone']);

$router->get('/strategy', [StrategyController::class, 'index']);
$router->post('/strategy', [StrategyController::class, 'save']);

$router->get('/admin/users', [AdminController::class, 'users']);
$router->post('/admin/users', [AdminController::class, 'storeUser']);
$router->post('/admin/users/{id}', [AdminController::class, 'updateUser']);
$router->get('/admin/integrations', [AdminController::class, 'integrations']);
$router->post('/admin/integrations', [AdminController::class, 'storeSource']);
$router->post('/admin/integrations/{id}/test', [AdminController::class, 'testSource']);
$router->post('/admin/import', [AdminController::class, 'import']);
$router->get('/admin/audit', [AdminController::class, 'audit']);
$router->post('/notifications/read', [AdminController::class, 'readNotifications']);

$router->get('/reports/scorecard', [ReportController::class, 'scorecard']);
