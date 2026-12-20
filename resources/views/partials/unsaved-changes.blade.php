{{--
    The package's "leave without saving?" guard (README "Unsaved changes"), with the nonce LabMan's CSP asks for.
    labman.css only gives its dialog LabMan's colours.
--}}
<x-foundation::unsaved-changes :nonce="$cspNonce ?? null" />
