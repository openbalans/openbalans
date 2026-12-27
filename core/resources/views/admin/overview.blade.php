@extends('openbalans::admin.frame')

@section('title', __('openbalans::admin.overview.title'))

@section('content')
    <div class="ob-admin-head">
        <h1>{{ __('openbalans::admin.overview.title') }}</h1>
        <p>{{ __('openbalans::admin.overview.intro') }}</p>
    </div>

    @if ($enabled)
        <p class="ob-admin-done" role="status">{{ __('openbalans::admin.overview.enabled', ['name' => $enabled]) }}</p>
    @endif

    <section class="ob-attention" aria-labelledby="attention">
        <h2 id="attention">{{ __('openbalans::admin.attention.title') }}</h2>
        @forelse ($waiting as $extension)
            <div class="ob-task">
                <div>
                    <b>{{ __('openbalans::admin.attention.installed', ['name' => $extension->name]) }}</b>
                    <span>{{ __('openbalans::admin.attention.installed_text', ['maker' => $extension->isFromOpenbalans ? __('openbalans::admin.openbalans') : ($extension->author === null ? $extension->vendor : __('openbalans::admin.maker', ['author' => $extension->author, 'vendor' => $extension->vendor]))]) }}</span>
                </div>
                @php([$vendor, $name] = explode('/', $extension->package, 2))
                <a @class(['ob-task-link', 'ob-task-primary' => $loop->first]) href="{{ route('admin.extension', ['vendor' => $vendor, 'name' => $name]) }}">{{ __('openbalans::admin.attention.review') }}</a>
            </div>
        @empty
            <div class="ob-task">
                <div>
                    <b>{{ __('openbalans::admin.attention.nothing') }}</b>
                    <span>{{ __('openbalans::admin.attention.nothing_text') }}</span>
                </div>
            </div>
        @endforelse
    </section>

    <section class="ob-admin-tiles" aria-label="{{ __('openbalans::admin.parts') }}">
        <div class="ob-admin-tile">
            <h2>{{ __('openbalans::admin.extensions') }}</h2>
            <p>{{ __('openbalans::admin.extensions_count', ['on' => $on, 'off' => count($waiting)]) }}</p>
        </div>
    </section>

    <section class="ob-admin-log" aria-labelledby="log">
        <h2 id="log">{{ __('openbalans::admin.log.title') }}</h2>
        @if ($lines === [])
            <p>{{ __('openbalans::admin.log.empty') }}</p>
        @else
            <ul>
                @foreach ($lines as $line)
                    <li>
                        <time datetime="{{ $line['at'] }}">{{ $line['when'] }}</time>
                        <span>@if ($line['isKnown']){{ $line['event'] }}@else<code>{{ $line['event'] }}</code>@endif{{ $line['isDone'] ? '' : __('openbalans::admin.log.not_done') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
