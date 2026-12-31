<x-mail::message>
# {{ __(':name shared ":item" with you', ['name' => $by->name, 'item' => $node->name]) }}

@if ($note)
{{ $note }}
@endif

<x-mail::button :url="$url">
{{ $permission->email ? __('Make your account') : __('Open') }}
</x-mail::button>
</x-mail::message>
