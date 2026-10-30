@extends('errors.layout')

@section('code', '404')
@section('title', 'Halaman tidak ditemukan')
@section('message', 'Mungkin alamatnya salah ketik, atau halamannya sudah dipindah. Yuk kembali ke jalur yang benar.')
@section('icon')<x-icon name="compass" stroke="2" />@endsection
