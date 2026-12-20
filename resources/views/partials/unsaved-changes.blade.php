{{--
    The package's "leave without saving?" guard (README "Unsaved changes"). Its script is inline and takes no
    nonce, and LabMan's CSP runs no other inline script, so the nonce is added here. LabMan has no Alpine or
    Tailwind: labman.js attaches the guard to each [x-unsaved], and labman.css styles the question.
--}}
{!! str_replace('<script data-navigate-once>', '<script data-navigate-once nonce="'.e($cspNonce ?? '').'">', view('foundation::components.unsaved-changes')->render()) !!}
