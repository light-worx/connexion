<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class BookingController extends Controller
{
    public function book(): View|RedirectResponse
    {
        abort_unless(setting('property_module'), 404);

        if (! Tenant::where('active', true)->whereKey(session('booking_tenant_id'))->exists()) {
            return redirect()->route('booking.sign-in');
        }

        return view('booking.book');
    }

    public function signIn(): View
    {
        abort_unless(setting('property_module'), 404);

        return view('booking.sign-in');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        abort_unless(setting('property_module'), 404);

        $email = $request->validate(['email' => ['required', 'email']])['email'];

        foreach (Tenant::where('active', true)->where('email', $email)->get() as $tenant) {
            $url = URL::temporarySignedRoute('booking.enter', now()->addMinutes(30), ['tenant' => $tenant->id]);

            // Sent after the response, so timing doesn't reveal whether the address is known
            defer(fn () => Mail::raw(
                "Use this link within 30 minutes to book a room for {$tenant->tenant}:\n\n{$url}",
                fn ($message) => $message->to($tenant->email)->subject('Your booking sign-in link'),
            ));
        }

        return back()->with('message', 'If that address belongs to a venue user, we have emailed a sign-in link.');
    }

    public function enter(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($tenant->active, 403);

        $request->session()->regenerate();
        $request->session()->put('booking_tenant_id', $tenant->id);

        return redirect()->route('booking.book');
    }

    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget('booking_tenant_id');

        return redirect()->route('booking.sign-in');
    }
}