<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reminders to come back to a link.
 *
 * @since 0.23.0
 */
class ReminderController extends Controller
{
    /**
     * @since 0.23.0
     */
    public function index(): View
    {
        return view('reminders.index', [
            'reminders' => Item::query()->withoutBodies()->whereNotNull('remind_on')->orderBy('remind_on')->orderBy('id')->limit(200)->get(),
        ]);
    }

    /**
     * Set a reminder for a chosen day, or for one of the ready choices, which
     * are worked out here so that an old page cannot send an old date.
     *
     * @since 0.23.0
     */
    public function store(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate([
            'when' => ['nullable', Rule::in(['tomorrow', 'weekend', 'next-week'])],
            'remind_on' => ['required_without:when', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $day = match ($data['when'] ?? null) {
            'tomorrow' => today()->addDay(),
            // On a Saturday that is the Sunday; on a Sunday, the next Saturday.
            'weekend' => today()->isSaturday() ? today()->addDay() : today()->next('Saturday'),
            'next-week' => today()->next('Monday'),
            default => null,
        };

        $item->forceFill(['remind_on' => $day?->toDateString() ?? $data['remind_on']])->save();

        return back()->with('status', 'Reminder set.');
    }

    /**
     * @since 0.23.0
     */
    public function destroy(Item $item): RedirectResponse
    {
        $item->forceFill(['remind_on' => null])->save();

        return back()->with('status', 'Reminder removed.');
    }
}
