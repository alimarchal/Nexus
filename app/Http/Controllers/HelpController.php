<?php

namespace App\Http\Controllers;

use App\Support\HelpGuides;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The Urdu help catalog (/guides) and each module's full guide with screenshots (/guides/{guide}).
 * A guide is listed and opened only with its module's view permission. The Help window of a screen loads its topics
 * (/guides/{guide}/topics) when it is first opened, so the screens themselves stay light.
 */
class HelpController extends Controller
{
    public function index(Request $request): View
    {
        return view('help.index', ['guides' => HelpGuides::visibleTo($request->user())]);
    }

    public function show(Request $request, string $guide): View
    {
        $definition = $this->visibleGuide($request, $guide);

        return view('help.show', ['guide' => $guide, 'definition' => $definition, 'guides' => HelpGuides::visibleTo($request->user())]);
    }

    public function topics(Request $request, string $guide): Response
    {
        $this->visibleGuide($request, $guide);

        return response()->view('help.window-topics', ['guide' => $guide]);
    }

    /**
     * The guide's definition, if the user may open it; 403 for a guide of another module, 404 for an unknown one.
     *
     * @return array<string, mixed>
     */
    private function visibleGuide(Request $request, string $guide): array
    {
        $definition = HelpGuides::visibleTo($request->user())[$guide] ?? null;
        abort_if($definition === null, HelpGuides::get($guide) ? 403 : 404);

        return $definition;
    }
}
