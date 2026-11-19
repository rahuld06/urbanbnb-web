@if (\App\Support\Settings::isTesting())
    {{-- Shown on every page while the site is in testing. An admin can switch
         this off from the dashboard once the platform is genuinely live. --}}
    <div class="relative z-50 bg-[#B4651F] text-white" role="status">
        <div class="mx-auto flex max-w-[1280px] flex-wrap items-center gap-x-3 gap-y-1 px-4 py-1.5 text-xs sm:px-6 sm:py-2.5 sm:text-sm lg:px-10">
            <span class="flex items-center gap-2 font-bold">
                <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 sm:h-4 sm:w-4" fill="currentColor" aria-hidden="true">
                    <path d="M12 2 1 21h22L12 2Zm0 6 6.5 11h-13L12 8Zm-1 3v4h2v-4h-2Zm0 5v2h2v-2h-2Z"/>
                </svg>
                We are testing
            </span>
            <span class="text-white/90 sm:hidden">Bookings and payments aren't real yet.</span>
            <span class="hidden text-white/90 sm:inline">
                This site is not live yet. Bookings and payments here are not real, and anything you
                enter may be deleted.
            </span>
        </div>
    </div>
@endif
