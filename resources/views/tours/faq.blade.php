@extends('layouts.app')

@section('title', 'Tour FAQs | ' . config('app.name'))
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', [
        'pageTitle' => 'Tour FAQs',
        'metaDescription' => 'Find answers to common questions about planning, pricing and booking a private tour.',
        'canonicalUrl' => $search === '' && $faqs->currentPage() > 1
            ? route('tours.faqs', ['page' => $faqs->currentPage()])
            : route('tours.faqs'),
        'preserveCanonicalQuery' => $search === '' && $faqs->currentPage() > 1,
        'faqItems' => $search === '' ? $faqs->items() : [],
        'seoOverride' => ['is_indexable' => $search === ''],
    ])
@endpush

@push('styles')
    <style>
        .tour-faq-page { max-width: 860px; }
        .tour-faq-search { display: flex; gap: 12px; margin: 28px 0 32px; }
        .tour-faq-search input { min-width: 0; flex: 1; border: 1px solid #d9dee5; border-radius: 10px; padding: 13px 16px; }
        .tour-faq-search button { border: 0; border-radius: 10px; padding: 12px 22px; background: var(--primary-color, #176b57); color: #fff; font-weight: 600; }
        .tour-faq-row { border: 1px solid #e4e8ec; border-radius: 12px; padding: 18px 20px; margin-bottom: 12px; }
        .tour-faq-row summary { cursor: pointer; font-weight: 650; }
        .tour-faq-answer { padding-top: 14px; color: #5b6470; line-height: 1.7; }
        @media (max-width: 575px) { .tour-faq-search { flex-direction: column; } .tour-faq-search button { min-height: 48px; } }
    </style>
@endpush

@section('content')
    <section class="breadcrumb-section">
        <div class="container banner-content">
            <h1>Tour FAQs</h1>
            <ul class="breadcrumb-list">
                <li><a href="{{ route('home') }}">Home</a></li>
                <li><a href="{{ route('tours.index') }}">Plan a Tour</a></li>
                <li>FAQs</li>
            </ul>
        </div>
    </section>

    <main class="container tour-faq-page pt-5 pb-5">
        <header class="text-center">
            <h2>{{ $tourFaqCategory->name }}</h2>
            <p class="text-muted">Search answers about planning and booking your tour.</p>
        </header>

        <form class="tour-faq-search" method="GET" action="{{ route('tours.faqs') }}" role="search">
            <label class="visually-hidden" for="tour-faq-search">Search tour FAQs</label>
            <input id="tour-faq-search" type="search" name="search" value="{{ $search }}" placeholder="Search tour questions and answers…">
            <button type="submit">Search FAQs</button>
        </form>

        @if ($faqs->isNotEmpty())
            @foreach ($faqs as $faq)
                <details class="tour-faq-row">
                    <summary>{{ $faq->question }}</summary>
                    <div class="tour-faq-answer">{!! nl2br(e($faq->answer)) !!}</div>
                </details>
            @endforeach
            @if ($faqs->hasPages())
                <div class="mt-4">{{ $faqs->links() }}</div>
            @endif
        @else
            <div class="text-center py-5" role="status">
                <h3>No matching tour FAQs</h3>
                <p class="text-muted">Try another search or browse all tour questions.</p>
                @if ($search !== '') <a class="btn btn-outline-primary" href="{{ route('tours.faqs') }}">View all Tour FAQs</a> @endif
            </div>
        @endif
    </main>
@endsection
