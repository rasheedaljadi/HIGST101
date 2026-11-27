<!-- SEO Meta Content -->
@push('meta')
    <meta name="title" content="{{ $page->meta_title }}" />

    <meta name="description" content="{{ $page->meta_description }}" />

    <meta name="keywords" content="{{ $page->meta_keywords }}" />
@endpush

<!-- Page Layout -->
<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{ $page->meta_title }}
    </x-slot>

    <!-- Page Content -->
    @if ($page->url_key === 'about-us')
        <div class="w-full" v-pre>
            {!! $page->html_content !!}
        </div>
    @else
        <div class="container mt-8 px-[60px] max-lg:px-8">
            {!! $page->html_content !!}
        </div>
    @endif
</x-shop::layouts>