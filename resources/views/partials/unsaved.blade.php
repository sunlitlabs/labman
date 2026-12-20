{{--
    Foundation's "leave without saving?" guard. Forms opt in with x-unsaved; labman.js attaches it (no Alpine here).
    The component takes no nonce, and LabMan's CSP blocks an inline script without one, so it is added here.
--}}
{!! str_replace('<script data-navigate-once>', '<script data-navigate-once nonce="'.e($cspNonce ?? '').'">', view('foundation::components.unsaved-changes')->render()) !!}
