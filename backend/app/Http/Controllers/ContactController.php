<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ContactController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'website' => ['nullable', 'string'],
        ]);

        // `website` is a field people never see (it is hidden on the form). Only a script fills it in, so such a
        // message is dropped, with the same "ok" a real one gets so the script learns nothing.
        if (filled($validated['website'] ?? null)) {
            return response()->json(['ok' => true]);
        }

        ContactMessage::create(Arr::only($validated, ['name', 'email', 'subject', 'message']));

        return response()->json(['ok' => true]);
    }

    public function index(Request $request)
    {
        $messages = ContactMessage::orderByDesc('created_at')->get();

        if ($request->wantsJson()) {
            return response()->json($messages->map(fn (ContactMessage $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'subject' => $m->subject,
                'message' => $m->message,
                'created_at' => $m->created_at->toIso8601String(),
            ]));
        }

        return view('admin-messages', compact('messages'));
    }
}
