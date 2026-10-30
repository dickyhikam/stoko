@extends('errors.layout')

@section('code', '503')
@section('title', 'Sedang dalam perbaikan')
@section('message', 'Tosellba sedang diperbarui supaya makin nyaman dipakai. Kembali lagi sebentar lagi, data Anda aman.')
@section('icon')<x-icon name="wrench" stroke="2" />@endsection
@if(isset($exception) && trim($exception->getMessage()) !== '' && ! str_contains($exception->getMessage(), 'could not be found'))
@section('detail'){{ $exception->getMessage() }}@endsection
@endif
@section('actions')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Coba lagi
        <span class="arrow"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span>
    </button>
@endsection
