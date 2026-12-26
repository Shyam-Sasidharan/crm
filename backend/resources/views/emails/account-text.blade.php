{!! $brand !!}

{!! $heading !!}

@if ($name)
Hello {!! $name !!},

@endif
@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($action)
{!! $action[0] !!}: {!! $action[1] !!}

@endif
@foreach ($notes as $note)
{!! $note !!}
@endforeach
