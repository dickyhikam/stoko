@extends('errors.layout')

@section('code', '403')
@section('title', 'Akses ditolak')
@section('message', 'Akun Anda tidak punya izin untuk membuka halaman ini. Kalau merasa ini keliru, hubungi pemilik toko.')
@section('icon')<x-icon name="shield-x" stroke="2" />@endsection
@if(isset($exception) && trim($exception->getMessage()) !== '' && ! str_contains($exception->getMessage(), 'could not be found'))
@section('detail'){{ $exception->getMessage() }}@endsection
@endif
