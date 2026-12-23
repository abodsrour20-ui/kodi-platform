@extends('errors.layout')
@section('title', 'تعارض في العملية')
@section('code', '409')
@section('heading', 'حدث تعارض أثناء تنفيذ العملية')
@section('message')
    @php($msg = trim(isset($exception) ? $exception->getMessage() : ''))
    <p>{{ $msg !== '' && preg_match('/\p{Arabic}/u', $msg) ? $msg : 'ربما نُفذت العملية من نافذة أخرى؛ حدّث الصفحة وحاول مرة أخرى.' }}</p>
@endsection
