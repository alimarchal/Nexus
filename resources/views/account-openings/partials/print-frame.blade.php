{{--
    In the <head> of a print copy (old and new form, issue #301). Loaded in the hidden frame of the Print form button,
    the copy hides its own Print/Back buttons. Opened in a tab with "View copy", its own Print button counts the print
    the same as the Print form button, and simply opening the copy counts nothing.
--}}
<meta name="csrf-token" content="{{ csrf_token() }}">
<script>
    if (window.self !== window.top) {
        document.documentElement.classList.add('in-frame');
    }

    function aofPrintCopy() {
        fetch(@js(route('account-openings.print.record', $accountOpeningRequest)), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @js(csrf_token()) },
        }).catch(() => null).finally(() => window.print());
    }
</script>
<style>
    .in-frame .no-print, .in-frame .toolbar { display: none !important; }
</style>
