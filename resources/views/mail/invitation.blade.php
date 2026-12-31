<x-mail::message>
# {{ __(':name invites you to :app', ['name' => $by->name, 'app' => config('app.name')]) }}

<x-mail::button :url="$url">
{{ __('Make your account') }}
</x-mail::button>
</x-mail::message>
