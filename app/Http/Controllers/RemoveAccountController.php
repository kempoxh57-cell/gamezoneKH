<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use App\Models\User;
use App\Services\Fulfillment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RemoveAccountController extends Controller
{
    private function ensureCustomer(Request $request, User $user): void
    {
        abort_unless($user->role === 'customer' && ! $user->is($request->user()), 403);
    }

    public function confirm(Request $request, User $user): View
    {
        $this->ensureCustomer($request, $user);
        Fulfillment::expire();

        return view('admin.remove-account', [
            'customer' => $user->loadCount(['orders', 'activeOwnerships']),
            'pending' => $user->orders()->where('status', 'pending')->first(),
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureCustomer($request, $user);
        $request->validate(['confirm_removal' => 'required|accepted']);

        DB::transaction(function () use ($request, $user) {
            // Checkout takes the same lock before creating an order.
            $customer = User::lockForUpdate()->findOrFail($user->id);
            $this->ensureCustomer($request, $customer);
            if ($customer->orders()->where('status', 'pending')->lockForUpdate()->first()) {
                throw ValidationException::withMessages([
                    'account' => 'This customer has a pending payment. Wait for it to settle or expire before removing the account.',
                ]);
            }

            Password::deleteToken($customer);
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $customer->id)->delete();
            }
            $customer->notifications()->delete();
            $customer->wishlist()->delete();
            $customer->cart()->delete();
            if ($customer->hasVerifiedEmail()) {
                Subscriber::where('email', $customer->email)->delete();
            }
            $customer->ownerships()->where('status', 'active')->update([
                'status' => 'removed', 'update_available' => false,
            ]);

            // Retain the account ID for invoices, sold keys, refunds and audit history.
            $avatar = $customer->avatar;
            $customer->forceFill([
                'active' => false,
                'name' => 'Removed customer',
                'email' => 'removed-'.Str::uuid().'@deleted.invalid',
                'email_verified_at' => null,
                'google_id' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'avatar' => null,
            ])->save();
            $customer->delete();

            if ($avatar && preg_match('~^/storage/avatars/([a-f0-9-]{36}\.webp)$~D', $avatar, $match)) {
                DB::afterCommit(fn () => Storage::disk('public')->delete('avatars/'.$match[1]));
            }
        }, 3);

        return redirect('/admin/users')->with('success', 'Customer account removed.');
    }
}
