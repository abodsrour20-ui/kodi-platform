@extends('errors.layout')
@section('title', 'لا يمكن تنفيذ العملية')
@section('code', '422')
@section('heading', 'لا يمكن تنفيذ هذه العملية')
@section('message')
    @php($msg = trim(isset($exception) ? $exception->getMessage() : ''))
    <p>{{ $msg !== '' && preg_match('/\p{Arabic}/u', $msg) ? $msg : 'تحقق من البيانات المدخلة وحاول مرة أخرى.' }}</p>
@endsection
