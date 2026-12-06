<?php

use App\Models\BlogPost;
use function Livewire\Volt\layout;
use function Livewire\Volt\state;

layout('components.marketing-layout', [
    'title' => 'Blog',
    'description' => 'Product updates, guides, and tips for running your shop with Kipit POS.',
]);

state([
    'posts' => fn () => BlogPost::query()
        ->published()
        ->latest('published_at')
        ->limit(50)
        ->get(),
]);

?>

<div class="bg-white">
  <div class="max-w-5xl mx-auto py-12 md:py-16 px-6 lg:px-8">
    <div class="max-w-2xl mb-12 md:mb-16">
      <h1 class="text-4xl md:text-5xl font-extrabold tracking-tight text-gray-900 mb-3">Kipit Blog</h1>
      <p class="text-lg text-gray-600 leading-relaxed">Product updates, guides, and tips for running your shop.</p>
    </div>

    <div class="space-y-10">
      @forelse($posts as $post)
        <article class="group border-b border-gray-200 pb-10 last:border-0">
          <div class="@if($post->cover_image_url) sm:grid sm:grid-cols-[220px_1fr] sm:gap-8 sm:items-start @endif">
            @if($post->cover_image_url)
              <a href="{{ route('blog.show', $post->slug) }}" class="block mb-5 sm:mb-0 overflow-hidden rounded-xl">
                <img
                  src="{{ $post->cover_image_url }}"
                  alt="{{ $post->title }}"
                  class="w-full h-44 sm:h-36 object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                  loading="lazy"
                  decoding="async"
                >
              </a>
            @endif

            <div class="min-w-0">
              <p class="text-sm text-gray-500 mb-2">
                {{ optional($post->published_at)->format('F j, Y') }}
                @if($post->author)
                  <span class="mx-1">·</span> {{ $post->author->name }}
                @endif
              </p>
              <h2 class="text-2xl font-bold text-gray-900 mb-3 leading-snug">
                <a href="{{ route('blog.show', $post->slug) }}" class="hover:text-kipit-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-kipit-primary rounded">
                  {{ $post->title }}
                </a>
              </h2>
              @if($post->excerpt)
                <p class="text-gray-600 mb-4 leading-relaxed line-clamp-3">{{ $post->excerpt }}</p>
              @endif
              <a href="{{ route('blog.show', $post->slug) }}" class="inline-flex text-kipit-primary font-semibold hover:text-orange-700">
                Read more →
              </a>
            </div>
          </div>
        </article>
      @empty
        <div class="rounded-2xl border border-dashed border-gray-300 bg-gray-50 px-6 py-16 text-center">
          <p class="text-gray-600 text-lg">No posts published yet. Check back soon.</p>
        </div>
      @endforelse
    </div>
  </div>
</div>
