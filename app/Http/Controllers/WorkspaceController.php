<?php

namespace App\Http\Controllers;

use App\Support\WorkspaceMenu;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    /**
     * The Workspace menu: every module page the user may open, grouped by task (see WorkspaceMenu).
     */
    public function index(Request $request): View
    {
        return view('workspace.index', [
            'categories' => WorkspaceMenu::categoriesFor($request->user()),
        ]);
    }
}
