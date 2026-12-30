<?php
// Shared by the customer support APIs and Admin returns.
const PAILA_RETURN_REASONS = ['Damaged item', 'Wrong item', 'Missing parts', 'Not as described', 'Other'];
// stage => [return_requests.status, label the customer sees]
const PAILA_RETURN_STAGES = [
    'Pending Review' => ['requested', 'Pending'], 'Under Review' => ['requested', 'Under Review'],
    'Approved' => ['approved', 'Approved'], 'Refund Pending' => ['approved', 'Approved'], 'Replacement Pending' => ['approved', 'Approved'],
    'Refund Completed' => ['received', 'Approved'], 'Replacement Completed' => ['received', 'Approved'],
    'Return Completed' => ['closed', 'Completed'], 'Rejected' => ['rejected', 'Rejected'],
];

/** Validates [{n,u:data URL}] photos. Throws InvalidArgumentException with a message safe to show. */
function support_photos(mixed $list, array $have = []): array {
    foreach (is_array($list) ? $list : [] as $a) {
        $src = (string) ($a['u'] ?? '');
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/]+={0,2}$#D', $src)) throw new InvalidArgumentException('Only JPG, PNG or WEBP photos can be attached.');
        $have[] = ['n' => mb_substr((string) ($a['n'] ?? 'photo'), 0, 150), 'u' => $src];
    }
    // stays under XAMPP's default 1 MB max_allowed_packet
    if (strlen((string) json_encode($have)) > 900000) throw new InvalidArgumentException('Photos are too large. Attach fewer photos.');
    return $have;
}
