@props(['user', 'size' => ''])
<span {{ $attributes->merge(['class' => 'avatar '.$size]) }}>
    @if ($user->avatar_url)
        <img src="{{ $user->avatar_url }}" alt="">
    @else
        {{ $user->initials }}
    @endif
</span>
