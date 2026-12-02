<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Services\BroadcastService;
use App\Support\SystemSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Announcements from an administrator to a group of users. */
class NotificationController extends Controller
{
    public function __construct(private readonly BroadcastService $broadcasts)
    {
    }

    public function index(): View
    {
        $audiences = [];

        foreach (BroadcastService::AUDIENCES as $key => $label) {
            $audiences[$key] = ['label' => $label, 'count' => $this->broadcasts->recipientCount($key)];
        }

        return view('admin.notifications.index', [
            'audiences' => $audiences,
            'history' => Broadcast::query()->with('sender:id,name')->latest('id')->paginate(10),
            'enabled' => SystemSettings::notificationsEnabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(array_keys(BroadcastService::AUDIENCES))],
            'title' => ['required', 'string', 'min:3', 'max:80'],
            'message' => ['required', 'string', 'min:5', 'max:300'],
        ], [
            'audience.required' => 'Choose who should receive the message.',
            'audience.in' => 'Choose a group from the list.',
            'title.required' => 'Please enter a title.',
            'title.min' => 'The title must be at least 3 characters.',
            'title.max' => 'The title must not be longer than 80 characters.',
            'message.required' => 'Please write the message.',
            'message.min' => 'The message must be at least 5 characters.',
            'message.max' => 'The message must not be longer than 300 characters.',
        ]);

        try {
            $broadcast = $this->broadcasts->send(
                $request->user(),
                $data['audience'],
                trim((string) preg_replace('/\s+/u', ' ', $data['title'])),
                trim((string) preg_replace('/\s+/u', ' ', $data['message'])),
            );
        } catch (AdminActionException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.notifications.index')->with(
            'success',
            'Sent to '.number_format($broadcast->recipients_count).' '.($broadcast->recipients_count === 1 ? 'person' : 'people').'. They will see it in their notification bell.'
        );
    }
}