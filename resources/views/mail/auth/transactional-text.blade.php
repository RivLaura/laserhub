{{-- This view is the text/plain MIME part. HTML entities would change the displayed link. --}}
{!! $common['brand'] !!}
{!! $common['tagline'] !!}

{!! $content['title'] !!}
{!! $content['subtitle'] !!}

{!! $greeting !!}

@foreach ($content['paragraphs'] as $paragraph)
{!! $paragraph !!}

@endforeach
{!! $actionText !!}

{!! $common['security_title'] !!}
{!! $expiration !!} {!! $content['notice'] !!}

{!! $common['farewell'] !!}
{!! $common['signature'] !!}

{!! $common['alternative'] !!}
{!! $actionUrl !!}

{!! $common['footer'] !!}
