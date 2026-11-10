<main class="relative w-full min-h-dvh overflow-hidden bg-[#DCEBFA]"
      style="background-image: url('{{ asset('assets/images/banners/sky-soft.webp') }}'); background-position: center; background-size: cover;">
    <div class="absolute left-5 top-5 z-20 text-xs font-extrabold tracking-[.14em] text-[#254A78] sm:left-9 sm:top-8">TON-HR</div>
    <div class="relative flex min-h-dvh flex-col items-center justify-center px-5 pb-10 pt-14 text-center sm:px-10">
        <div class="relative flex h-[260px] w-full items-end justify-center sm:h-[min(52vh,520px)]" aria-hidden="true">
            <span class="absolute inset-x-0 top-0 select-none font-black leading-none tracking-[-.09em] text-white/80 text-[clamp(8rem,32vw,36rem)]">{{ $errorCode }}</span>
            <img src="{{ asset('assets/images/illustrations/errors/mascot-' . $errorCode . '.webp') }}"
                 alt="" width="320" height="390" decoding="async"
                 class="relative z-10 h-[260px] w-auto max-w-[78%] object-contain drop-shadow-[0_14px_18px_rgba(25,58,100,.16)] sm:h-full">
        </div>
        <div class="relative z-10 mt-4 max-w-lg sm:mt-6">
            <p class="mb-2 text-[11px] font-bold uppercase tracking-[.18em] text-[#2A63A2]">Lỗi {{ $errorCode }}</p>
            <h1 class="text-[1.65rem] font-extrabold tracking-tight text-[#1B2E50] sm:text-[2.15rem]">{{ $errorTitle }}</h1>
            <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-[#49617F]">{{ $errorMessage }}</p>
            @if (!empty($redirectSeconds))
                <p class="mt-2 text-xs text-[#5B718D]">Tự động quay lại sau <span id="pcrm419Secs">{{ $redirectSeconds }}</span> giây.</p>
            @endif
            <a href="{{ $errorTarget }}" class="mt-7 inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-white/80 bg-white px-6 py-2.5 text-sm font-bold text-[#1C365B] shadow-[0_6px_20px_rgba(42,83,134,.12)] transition hover:-translate-y-0.5 hover:shadow-[0_10px_24px_rgba(42,83,134,.16)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2F55E7]">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                {{ $errorButton }}
            </a>
        </div>
    </div>
</main>
