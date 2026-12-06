<?php

use App\Models\BlogPost;
use function Livewire\Volt\layout;
use function Livewire\Volt\mount;
use function Livewire\Volt\state;

layout('components.marketing-layout', [
    'title' => 'Blog',
    'description' => 'Product updates, guides, and tips for running your shop with Kipit POS.',
]);

state(['post' => null]);

mount(function (string $slug) {
    $post = BlogPost::query()->published()->where('slug', $slug)->first();
    if (! $post) {
        abort(404);
    }
    $this->post = $post;
});

?>

<div class="bg-white">
  <div class="max-w-3xl mx-auto py-12 md:py-16 px-6 lg:px-8">
    <a href="{{ route('blog.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-kipit-primary hover:text-orange-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-kipit-primary rounded">
      ← Back to blog
    </a>

    <article class="mt-8">
      <header class="mb-8">
        <p class="text-sm text-gray-500 mb-3">
          {{ optional($post->published_at)->format('F j, Y') }}
          @if($post->author)
            <span class="mx-1">·</span> {{ $post->author->name }}
          @endif
        </p>
        <h1 class="text-3xl md:text-4xl lg:text-5xl font-extrabold tracking-tight text-gray-900 leading-tight">
          {{ $post->title }}
        </h1>
        @if($post->excerpt)
          <p class="mt-4 text-lg text-gray-600 leading-relaxed">{{ $post->excerpt }}</p>
        @endif
      </header>

      @if($post->cover_image_url)
        <figure class="mb-10">
          <img
            src="{{ $post->cover_image_url }}"
            alt="{{ $post->title }}"
            class="w-full rounded-2xl object-cover max-h-[28rem]"
            loading="eager"
            decoding="async"
          >
        </figure>
      @endif

      <div class="blog-content prose prose-lg prose-orange max-w-none prose-headings:font-extrabold prose-a:text-kipit-primary">
        {!! $post->bodyHtml() !!}
      </div>
    </article>

    <div class="mt-14 pt-8 border-t border-gray-200">
      <a href="{{ route('blog.index') }}" class="inline-flex items-center text-sm font-medium text-gray-700 hover:text-kipit-primary">
        ← More articles
      </a>
    </div>
  </div>
</div>
