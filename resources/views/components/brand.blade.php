<a href="{{ $attributes->get('href', url('/')) }}" {{ $attributes->except('href')->merge(['class' => 'brand']) }}>
    <x-logo-mark />
    <span class="brand-name">SmartChat</span>
</a>
