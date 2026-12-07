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

        <header data-profile-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] px-4 py-5 text-white shadow-[0_14px_28px_-22px_rgb(20_38_63/0.68)] sm:px-8 sm:py-7 sm:shadow-[0_18px_36px_-24px_rgb(20_38_63/0.85)]">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand-soft">Account</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight sm:mt-2 sm:text-3xl">My Profile</h1>
            <p class="mt-3 text-sm text-blue-100 sm:mt-4">Your authenticated Instruments Desk identity.</p>
        </header>

        <section data-profile-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_18px_36px_-24px_rgb(15_23_42/0.26)]" aria-labelledby="profile-heading">
            <div data-profile-identity class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-4 sm:flex-nowrap sm:justify-between sm:px-7 sm:py-6">
                <div class="flex min-w-0 flex-[1_1_100%] items-center gap-4 sm:flex-1">
                    <span class="grid size-16 shrink-0 place-items-center rounded-full bg-brand-soft text-xl font-bold text-navy" aria-hidden="true">
                        {{ $profile['initials'] }}
                    </span>
                    <div data-profile-identity-details class="min-w-0">
                        <h2 id="profile-heading" class="break-words text-xl font-semibold text-navy">{{ $profile['full_name'] }}</h2>
                        <p class="mt-1 break-words text-sm text-muted">{{ $profile['role'] }}</p>
                    </div>
                </div>
                <span data-profile-status class="inline-flex w-fit items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold sm:shrink-0 {{ $profile['account_status'] === 'Active' ? 'bg-emerald-50 text-on-track' : 'bg-slate-100 text-muted' }}">
                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                    {{ $profile['account_status'] }}
                </span>
            </div>

            <div data-profile-information class="border-t border-line/80 px-4 py-4 sm:px-7 sm:py-6">
                <h3 class="text-base font-semibold tracking-tight text-navy">Account Information</h3>

                <dl class="mt-3 grid gap-x-8 sm:mt-5 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Full Name</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['full_name'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Username</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['username'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Email</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['email'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-[0.12em] text-muted">Application Role</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $profile['role'] }}</dd>
                    </div>
                </dl>
            </div>
        </section>
    </div>
</div>
