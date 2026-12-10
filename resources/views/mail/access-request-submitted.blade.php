New access request

Customer: {{ $accessRequest->user->name }} <{{ $accessRequest->user->email }}>
Etsy order ID: {{ $accessRequest->etsy_order_id }}
Submitted: {{ $accessRequest->updated_at->toDateTimeString() }}

1. Check this order ID in Etsy Shop Manager > Orders & Shipping.
2. Then approve or reject it here: {{ $adminUrl }}
