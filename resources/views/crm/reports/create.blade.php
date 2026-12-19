@extends('crm.layout')
@section('title', 'ساخت گزارش جدید')
@section('content')
    @include('crm.reports._builder', ['report' => null])
@endsection
