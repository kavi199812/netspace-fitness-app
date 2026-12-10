Hi {{ $accessRequest->user->name }},

We could not verify the Etsy order ID you entered ({{ $accessRequest->rejected_order_id }}).
@if ($accessRequest->admin_note)

Note from us: {{ $accessRequest->admin_note }}
@endif

Please open the app and enter the correct order ID from your Etsy purchase: {{ $appUrl }}
