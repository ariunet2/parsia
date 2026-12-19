@extends('crm.layout')
@section('title', 'ویرایش گزارش: ' . $report->name)
@section('content')
    @include('crm.reports._builder')
@endsection
