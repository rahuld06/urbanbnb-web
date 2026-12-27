{{-- Small actions show at once. If the server refuses, the page goes back and this box says why. --}}
<div id="notice" role="alert"
     class="pointer-events-none fixed inset-x-4 bottom-4 z-50 mx-auto w-fit max-w-md rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E] shadow-pill empty:hidden"></div>
<script>
    window.instant = (() => {
        const box = document.getElementById('notice');
        let timer = null;

        const notice = (text) => {
            box.textContent = text;
            clearTimeout(timer);
            timer = setTimeout(() => { box.textContent = ''; }, 7000);
        };

        /** Sends to the server. Throws an Error worded for people if it did not work. */
        const post = async (url, body) => {
            let response;
            try {
                response = await fetch(url, {
                    method: 'POST',
                    body,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    keepalive: true,   // still arrives if they leave the page straight away
                    signal: AbortSignal.timeout?.(20000),
                });
            } catch (error) {
                throw new Error('We could not reach UrbanBNB, so that was not saved. Check your connection and try again.');
            }

            const data = await response.json().catch(() => ({}));
            if (response.ok) return data;

            throw new Error({
                401: 'You have been signed out. Sign in again and retry.',
                404: 'That is no longer available. Refresh the page.',
                419: 'This page has been open too long. Refresh it and try again.',
                429: 'That was a lot of changes at once. Wait a minute and try again.',
            }[response.status] ?? ((response.status < 500 && data.message) || 'Something went wrong on our side, so that was not saved. Please try again.'));
        };

        /**
         * An on/off button. paint(on) draws it; flip() switches it on the server and returns its state there.
         * Quick taps are drawn straight away and sent one at a time, so the server ends on the last one.
         */
        const toggle = (on, paint, flip) => {
            let server = on;
            let want = on;
            let sending = false;

            return async () => {
                want = !want;
                paint(want);
                if (sending) return;

                sending = true;
                try {
                    while (want !== server) server = await flip();
                } catch (error) {
                    want = server;
                    paint(server);
                    notice(error.message);
                }
                sending = false;
            };
        };

        return { notice, post, toggle };
    })();
</script>
