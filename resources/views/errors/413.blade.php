@extends('errors.layout')
@section('title', 'الطلب كبير جدًا')
@section('code', '413')
@section('heading', 'الطلب كبير جدًا')
@section('message')
    <p>حجم البيانات المرسلة أكبر من المسموح. صغّر حجم الملف أو البيانات ثم حاول مرة أخرى.</p>
@endsection
