<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Permission;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Organization;

final class DashboardController
{
    public function index(Request $request): Response
    {
        $user = Auth::user();
        $orgId = Auth::organizationId();
        $organization = $orgId === null ? null : Organization::find($orgId);
        if ($user === null || $orgId === null || $organization === null) {
            return Response::abort(404);
        }

        return View::render('dashboard/index', [
            'title' => 'Dashboard',
            'breadcrumbs' => [['Overview', null]],
            'organization' => $organization,
            'memberCount' => Organization::memberCount($orgId),
            'roleCount' => Organization::roleCount($orgId),
            'roles' => Permission::roleNames((int) $user['id'], $orgId),
            'permissions' => Permission::keys((int) $user['id'], $orgId),
        ]);
    }
}
