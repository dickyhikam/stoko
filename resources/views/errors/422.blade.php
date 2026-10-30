@extends('errors.layout')

@section('code', '422')
@section('title', 'Data tidak bisa diproses')
@section('message', 'Ada isian yang belum sesuai. Kembali, periksa lagi, lalu kirim ulang.')
@section('icon')<x-icon name="file-x" stroke="2" />@endsection
@if(isset($exception) && trim($exception->getMessage()) !== '' && ! str_contains($exception->getMessage(), 'could not be found'))
@section('detail'){{ $exception->getMessage() }}@endsection
@endif
