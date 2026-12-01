<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MessageTemplateController extends Controller
{
    public function index(): View
    {
        $templates = MessageTemplate::latest()->paginate(15);

        return view('templates.index', compact('templates'));
    }

    public function create(): View
    {
        return view('templates.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        MessageTemplate::create($data);

        return redirect()->route('templates.index')->with('success', 'Template berhasil dibuat.');
    }

    public function edit(MessageTemplate $template): View
    {
        return view('templates.edit', compact('template'));
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        $template->update($this->validated($request));

        return redirect()->route('templates.index')->with('success', 'Template berhasil diperbarui.');
    }

    public function destroy(MessageTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('success', 'Template berhasil dihapus.');
    }

    /**
     * @return array{name: string, body: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
    }
}
