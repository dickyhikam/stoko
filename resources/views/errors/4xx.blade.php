@extends('errors.layout')

@section('code'){{ isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : '400' }}@endsection
@section('title', 'Ada yang tidak beres')
@section('message', 'Permintaan tadi tidak bisa kami proses. Coba ulangi dari halaman sebelumnya.')
@section('icon')<x-icon name="alert" stroke="2" />@endsection
