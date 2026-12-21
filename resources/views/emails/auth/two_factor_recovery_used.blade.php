@extends('rivet::emails.layout')

@section('title', trans('rivet::mail.subject_two_factor_recovery_used'))

@section('body')
    <p style="margin:0 0 20px;">
        {{ trans('rivet::mail.two_factor_recovery_used_intro', [ 'login' => $user->login ]) }}
    </p>

    <p style="margin:0;font-size:13px;color:#8a8f98;">
        {{ trans('rivet::mail.two_factor_recovery_remaining', [ 'count' => $remaining ]) }}
    </p>
@endsection
