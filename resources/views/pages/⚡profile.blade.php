<?php

use App\Authorization\AuthenticatedUserProfile;
use App\Models\User;
use Livewire\Component;

new class extends Component
{
    /** @var array{full_name: string, username: string, email: string, role: string, account_status: string, initials: string} */
    public array $profile = [];

    public function mount(AuthenticatedUserProfile $profiles): void
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        $this->profile = $profiles->resolve($user);
    }
};
?>

<div data-profile-page class="px-4 py-8 sm:px-6 lg:px-10">
    <div class="mx-auto flex max-w-5xl flex-col gap-6 xl:gap-8">
        <a href="{{ route('home') }}" class="ui-button-outline w-fit gap-2" data-profile-back>
            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7" />
            </svg>
            Back to Home
        </a>

        <header data-profile-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] px-5 py-6 text-white shadow-[0_18px_36px_-24px_rgb(20_38_63/0.85)] sm:px-8 sm:py-7">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand-soft">Account</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">My Profile</h1>
            <p class="mt-4 text-sm text-blue-100">Your authenticated Instruments Desk identity.</p>
        </header>

        <section data-profile-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_18px_36px_-24px_rgb(15_23_42/0.26)]" aria-labelledby="profile-heading">
            <div class="flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-6">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="grid size-16 shrink-0 place-items-center rounded-full bg-brand-soft text-xl font-bold text-navy" aria-hidden="true">
                        {{ $profile['initials'] }}
                    </span>
                    <div class="min-w-0">
                        <h2 id="profile-heading" class="break-words text-xl font-semibold text-navy">{{ $profile['full_name'] }}</h2>
                        <p class="mt-1 break-words text-sm text-muted">{{ $profile['role'] }}</p>
                    </div>
                </div>
                <span class="inline-flex w-fit items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold {{ $profile['account_status'] === 'Active' ? 'bg-emerald-50 text-on-track' : 'bg-slate-100 text-muted' }}">
                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                    {{ $profile['account_status'] }}
                </span>
            </div>

            <div class="border-t border-line/80 px-5 py-5 sm:px-7 sm:py-6">
                <h3 class="text-sm font-semibold text-navy">Account Information</h3>

                <dl class="mt-5 grid gap-x-8 sm:grid-cols-2">
                    <div class="border-b border-line/70 pb-4 sm:pb-5">
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Full Name</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['full_name'] }}</dd>
                    </div>
                    <div class="border-b border-line/70 pb-4 sm:pb-5">
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Username</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['username'] }}</dd>
                    </div>
                    <div class="pt-4 sm:pt-5">
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Email</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['email'] }}</dd>
                    </div>
                    <div class="pt-4 sm:pt-5">
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Application Role</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['role'] }}</dd>
                    </div>
                </dl>
            </div>
        </section>
    </div>
</div>
