@php
    $ad = $entry ?? $crud->getCurrentEntry();
@endphp

@include('admin.partials.mokas_ad_style')

<div class="mokas-ad-ro">
    @if (!empty($ad->foto))
        <div class="ro-fotos">
            @foreach (\App\Models\MokasAd::SLOT_FOTO as $slot)
                @php($path = $ad->foto[$slot] ?? null)
                @if ($path)
                    <a class="ro-foto" href="{{ asset($path) }}" target="_blank" rel="noopener noreferrer">
                        <img src="{{ asset($path) }}" alt="{{ ucfirst(str_replace('_', ' ', $slot)) }}" loading="lazy">
                        <span>{{ ucfirst(str_replace('_', ' ', $slot)) }}</span>
                    </a>
                @endif
            @endforeach
        </div>
        <p class="ro-note">Klik foto untuk membuka ukuran penuh di tab baru.</p>
    @else
        <p class="ro-empty">Belum ada foto yang diunggah.</p>
    @endif
</div>
