@extends('errors.layout')
@section('title', 'غير مسموح بالوصول')
@section('code', '403')
@section('heading', 'غير مسموح بالوصول إلى هذه الصفحة')
@section('message')
    @php($msg = trim(isset($exception) ? $exception->getMessage() : ''))
    <p>{{ $msg !== '' && preg_match('/\p{Arabic}/u', $msg) ? $msg : 'حسابك الحالي لا يملك صلاحية فتح هذه الصفحة.' }}</p>
@endsection
