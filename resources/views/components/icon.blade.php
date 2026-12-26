@props(['name', 'stroke' => \App\Support\Icon::STROKE])
{!! \App\Support\Icon::svg($name, (string) $attributes->get('class'), (float) $stroke) !!}