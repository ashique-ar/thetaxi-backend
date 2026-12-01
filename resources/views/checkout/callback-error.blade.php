@extends('layouts.app')

@section('title', 'Payment Update')

@section('content')
    <div class="container {{ theme_class('payment-callback') }} pt-100 mb-100">
        <div class="alert alert-warning">
            <h4>We Couldn’t Confirm Your Payment</h4>
            <p>{{ $message ?? 'We couldn’t match this payment to a booking.' }}</p>
            <p>Please <a href="{{ route('contact') }}">contact us</a> with your payment details so we can help.</p>
            <a href="{{ route('home') }}" class="primary-btn1 mt-3">Back to Home</a>
        </div>
    </div>
@endsection
