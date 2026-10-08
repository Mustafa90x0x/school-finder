<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * صفحات موقع EduHub العام (landing) — بلا جلسة وبلا صلاحية.
 * المسار "/" يخدم الواجهة؛ لوحة التحكم تبقى على /dashboard.
 */
class LandingController extends Controller
{
    public function index(): View
    {
        return view('eduhub.home');
    }

    public function questions(): View
    {
        return view('eduhub.questions');
    }
}
