@extends('errors.layout')
@section('title', 'خطأ في الخادم')
@section('code', '500')
@section('heading', 'حدث خطأ غير متوقع')
@section('message')
    <p>نعتذر عن هذا الخلل. حاول مرة أخرى بعد قليل، وإن تكرر الخطأ تواصل مع إدارة المنصة.</p>
@endsection
