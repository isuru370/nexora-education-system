@php($badge = ['open' => 'nx-badge-amber', 'closed' => 'nx-badge-blue', 'received' => 'nx-badge-green'][$status] ?? 'nx-badge-gray')
<span class="nx-badge {{ $badge }}">{{ ['open' => 'Open', 'closed' => 'Closed, not received', 'received' => 'Received'][$status] ?? $status }}</span>
