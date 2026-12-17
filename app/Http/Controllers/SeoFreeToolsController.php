<?php

namespace App\Http\Controllers;

use App\Services\Remitova\SeoFreeTools;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class SeoFreeToolsController extends Controller
{
    public function index(Request $request, SeoFreeTools $tools): View
    {
        $selected = (string) $request->query('tool', 'title_length');
        if (! array_key_exists($selected, $tools->tools())) $selected = 'title_length';

        return view('remitova.seo-tools', [
            'tools' => $tools->tools(), 'selected' => $selected, 'result' => null,
            'input' => [],
        ]);
    }

    public function run(Request $request, SeoFreeTools $tools): View|RedirectResponse
    {
        $data = $request->validate([
            'tool' => ['required', 'string', Rule::in(array_keys($tools->tools()))],
            'title' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:5000',
            'content' => 'nullable|string|max:50000',
            'keyword' => 'nullable|string|max:300',
            'html' => 'nullable|string|max:50000',
            'urls' => 'nullable|string|max:50000',
            'page_url' => 'nullable|string|max:2048',
        ]);
        try {
            $result = $tools->run($data['tool'], $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['tool_input' => $exception->getMessage()]);
        }

        return view('remitova.seo-tools', [
            'tools' => $tools->tools(), 'selected' => $data['tool'], 'result' => $result,
            'input' => $data,
        ]);
    }
}
