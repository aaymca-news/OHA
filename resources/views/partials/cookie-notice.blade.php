{{--
    The cookie notice (decided 29 Nov 2026), on every page: the front page, sign-in, the platform
    and the demo. The platform sets only essential cookies (signing in, the form security token,
    "Keep me signed in", the remembered device, and on the demo the visitor's demo account), so
    it informs rather than asks: there is nothing to decline. OK hides it on this browser; the
    choice is kept in the browser itself, not in a cookie. Plain JavaScript, as the front page
    loads no Alpine. Hidden until the script shows it, so it never flashes for those who saw it.
--}}
<div id="cookie-notice" hidden role="region" aria-label="Cookies"
     class="fixed inset-x-md bottom-md z-40 mx-auto max-w-[40rem] rounded-2xl border border-[#e7e5e0] bg-surface-container-lowest p-md shadow-[0_12px_40px_rgba(20,20,20,0.14)]">
    <div class="flex flex-col sm:flex-row sm:items-center gap-sm">
        <div class="flex flex-1 items-start sm:items-center gap-sm">
            <span class="material-symbols-outlined flex-none text-[1.5rem] text-on-surface-variant" aria-hidden="true">cookie</span>
            <p class="text-[0.875rem] text-on-surface">
                This site uses only essential cookies, to sign you in and keep your account secure.
                <a href="{{ route('privacy') }}#cookies" class="font-semibold underline decoration-[#d3d0c9] underline-offset-2 hover:decoration-on-surface">Read our Privacy Notice</a>
            </p>
        </div>
        <x-button type="button" size="sm" id="cookie-notice-ok" class="self-end sm:self-auto flex-none">OK</x-button>
    </div>
</div>
<script>
    (function () {
        var key = 'oha.cookieNotice', seen = null;
        try { seen = localStorage.getItem(key); } catch (e) { /* storage blocked: show it each time */ }
        if (seen === '1') { return; }
        var notice = document.getElementById('cookie-notice');
        notice.hidden = false;
        document.getElementById('cookie-notice-ok').addEventListener('click', function () {
            try { localStorage.setItem(key, '1'); } catch (e) { /* storage blocked */ }
            notice.hidden = true;
        });
    })();
</script>
