<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;

final class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('admin.dashboard', [
            'companyCount' => Company::count(),
            'activeCompanies' => Company::where('is_active', true)->count(),
            'userCount' => User::count(),
        ]);
    }
}
