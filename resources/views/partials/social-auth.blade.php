@php
    $firebase = config('firebase.web');
    $ready = filled($firebase['api_key']) && filled(config('firebase.project_id'));
    // "link": add a verified Gmail or mobile number to the signed-in account instead of signing in.
    $linkMode = ($mode ?? 'signin') === 'link';
    $showGoogle = $showGoogle ?? true;
    $showPhone = $showPhone ?? true;
@endphp

@if ($ready)
    <div class="{{ $linkMode ? '' : 'mt-7' }}">
        @unless ($linkMode)
        <div class="flex items-center gap-4 text-sm text-muted">
            <span class="h-px flex-1 bg-line"></span>
            <span>or</span>
            <span class="h-px flex-1 bg-line"></span>
        </div>
        @endunless

        @if ($showGoogle)
        <button type="button" id="google-signin"
                class="btn btn-outline mt-5 w-full justify-center gap-3">
            <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" aria-hidden="true">
                <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5a5.6 5.6 0 0 1-2.4 3.7v3h3.9c2.3-2.1 3.5-5.2 3.5-8.9Z"/>
                <path fill="#34A853" d="M12 24c3.2 0 5.9-1.1 7.9-2.9l-3.9-3c-1.1.7-2.4 1.2-4 1.2-3.1 0-5.7-2.1-6.6-4.9H1.4v3.1A12 12 0 0 0 12 24Z"/>
                <path fill="#FBBC05" d="M5.4 14.4a7.2 7.2 0 0 1 0-4.6V6.7H1.4a12 12 0 0 0 0 10.7l4-3Z"/>
                <path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.5 1.8l3.4-3.4A12 12 0 0 0 1.4 6.7l4 3.1C6.3 6.9 8.9 4.8 12 4.8Z"/>
            </svg>
            {{ $linkMode ? 'Verify your Gmail with Google' : 'Continue with Google' }}
        </button>
        @endif

        @if ($showPhone)
        <button type="button" id="phone-signin"
                class="btn btn-outline mt-3 w-full justify-center gap-3">
            <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] text-brand" fill="currentColor" aria-hidden="true">
                <path d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm5 17.5a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4ZM7 4v14h10V4H7Z"/>
            </svg>
            {{ $linkMode ? 'Verify your mobile number by SMS' : 'Continue with a phone number' }}
        </button>

        {{-- Phone step: number, then the six-digit code --}}
        <div id="phone-panel" class="mt-4 {{ $linkMode ? '' : 'hidden' }} rounded-xl border border-line p-4">
            <label class="block">
                <span class="label mb-1">Mobile number</span>
                <input id="phone-number" type="tel" inputmode="tel" placeholder="+91 98765 43210"
                       value="{{ $prefillPhone ?? '' }}" class="field num" autocomplete="tel">
            </label>
            <button type="button" id="send-code" class="btn btn-primary mt-3 w-full justify-center">
                Send code
            </button>

            <div id="code-step" class="mt-4 hidden">
                <label class="block">
                    <span class="label mb-1">Six-digit code</span>
                    <input id="otp-code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code"
                           class="field num tracking-[0.4em]">
                </label>
                <button type="button" id="verify-code" class="btn btn-primary mt-3 w-full justify-center">
                    {{ $linkMode ? 'Verify' : 'Verify and sign in' }}
                </button>
            </div>

            <p class="mt-3 text-xs text-muted">
                We send one SMS to confirm the number. Standard rates apply.
            </p>
        </div>
        @endif

        <p id="social-error" class="mt-3 hidden rounded-lg bg-[#FDF3F1] px-3 py-2 text-sm text-[#B3261E]"></p>

        {{-- reCAPTCHA anchor: Firebase requires it before sending any SMS --}}
        <div id="recaptcha-container" class="mt-3"></div>
    </div>

    @push('scripts')
    <script type="module">
        import { initializeApp } from 'https://www.gstatic.com/firebasejs/10.14.1/firebase-app.js';
        import {
            getAuth, GoogleAuthProvider, signInWithPopup,
            RecaptchaVerifier, signInWithPhoneNumber,
        } from 'https://www.gstatic.com/firebasejs/10.14.1/firebase-auth.js';

        const app = initializeApp({
            apiKey: @json($firebase['api_key']),
            authDomain: @json($firebase['auth_domain']),
            projectId: @json(config('firebase.project_id')),
            appId: @json($firebase['app_id']),
            messagingSenderId: @json($firebase['sender_id']),
        });

        const auth = getAuth(app);
        auth.languageCode = 'en';

        const errorBox = document.getElementById('social-error');
        const show = (message) => {
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        };
        const clear = () => errorBox.classList.add('hidden');

        /** Hand the Firebase token to our server, which verifies it and starts a session. */
        async function completeSignIn(user) {
            const idToken = await user.getIdToken(true);

            const response = await fetch(@json($linkMode ? route('host.link-contact') : route('auth.social')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ id_token: idToken }),
            });

            const data = await response.json();

            if (!response.ok) {
                show((data.errors && data.errors.id_token && data.errors.id_token[0]) || data.message || 'We could not sign you in. Please try again.');
                return;
            }

            if (data.redirect) window.location.href = data.redirect; else window.location.reload();
        }

        document.getElementById('google-signin')?.addEventListener('click', async () => {
            clear();
            try {
                const provider = new GoogleAuthProvider();
                provider.setCustomParameters({ prompt: 'select_account' });
                const result = await signInWithPopup(auth, provider);
                await completeSignIn(result.user);
            } catch (error) {
                if (error.code === 'auth/popup-closed-by-user') return;
                show('Google sign-in did not finish. Please try again.');
            }
        });

        const panel = document.getElementById('phone-panel');
        document.getElementById('phone-signin')?.addEventListener('click', () => {
            panel.classList.toggle('hidden');
            document.getElementById('phone-number').focus();
        });

        let confirmation = null;

        document.getElementById('send-code')?.addEventListener('click', async () => {
            clear();
            const number = document.getElementById('phone-number').value.replace(/\s+/g, '');

            if (!/^\+[1-9]\d{7,14}$/.test(number)) {
                show('Include the country code, like +919876543210.');
                return;
            }

            try {
                // One verifier per page load; Firebase reuses it for resends.
                window.recaptchaVerifier ||= new RecaptchaVerifier(auth, 'recaptcha-container', { size: 'invisible' });

                confirmation = await signInWithPhoneNumber(auth, number, window.recaptchaVerifier);
                document.getElementById('code-step').classList.remove('hidden');
                document.getElementById('otp-code').focus();
            } catch (error) {
                show(error.code === 'auth/too-many-requests'
                    ? 'Too many attempts from this device. Try again later.'
                    : 'We could not send a code to that number.');
            }
        });

        document.getElementById('verify-code')?.addEventListener('click', async () => {
            clear();
            const code = document.getElementById('otp-code').value.trim();

            if (!/^\d{6}$/.test(code) || confirmation === null) {
                show('Enter the six-digit code we sent you.');
                return;
            }

            try {
                const result = await confirmation.confirm(code);
                await completeSignIn(result.user);
            } catch (error) {
                show('That code was wrong or has expired. Ask for a new one.');
            }
        });
    </script>
    @endpush
@endif
