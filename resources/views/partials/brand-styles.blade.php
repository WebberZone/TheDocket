@foreach (\App\Support\Branding::stylesheets() as $stylesheet)
<link rel="stylesheet" href="{{ $stylesheet }}">
@endforeach
