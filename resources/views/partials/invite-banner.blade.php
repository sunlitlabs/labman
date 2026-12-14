{{-- On the sign-in and sign-up pages: that an invitation is waiting. --}}
@php($waiting = app(\Sunlit\Foundation\Invitations\Invitations::class)->waiting())
@if ($waiting)
    <div class="flash" role="status">{{ $waiting->inviter ? $waiting->inviter->name.' invited you.' : 'You have been invited.' }} Sign in or create your account to use it.</div>
@endif
