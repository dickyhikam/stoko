{{-- Versi teks biasa; {!! !!} supaya & di tautan tidak berubah jadi &amp; --}}
{!! $heading !!}

{!! $greeting !!}

@foreach($plainLines as $line)
{!! $line !!}

@endforeach
{!! $actionText !!}:
{!! $actionUrl !!}

@if($callout)
{!! $callout['text'] !!}

@endif
@if($footnote)
{!! $footnote !!}

@endif
--
Email otomatis dari Tosellba.
