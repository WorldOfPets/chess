@props(['url', 'size' => 200, 'label' => 'QR-код'])

<div class="qr-card" role="img" aria-label="{{ $label }}">
    {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
        ->size($size)
        ->margin(1)
        ->backgroundColor(255, 255, 255)
        ->color(19, 28, 22)
        ->generate($url) !!}
</div>
