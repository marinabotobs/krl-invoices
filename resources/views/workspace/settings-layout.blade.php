@extends('workspace.layout')
@section('compat', '1')
@section('own-flashes', '1')
@section('workspace')
    <div class="iai-settings">
        @yield('content_header')
        @yield('content')
    </div>
@stop
