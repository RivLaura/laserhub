@php
    $displayName = config('app.display_name');
    $brandSuffix = ' - '.$displayName;
    $documentTitle = $displayName;

    if (filled($pageTitle) && $pageTitle !== $displayName) {
        $documentTitle = str_ends_with($pageTitle, $brandSuffix) ? $pageTitle : $pageTitle.$brandSuffix;
    }
@endphp

<title>{{ $documentTitle }}</title>
