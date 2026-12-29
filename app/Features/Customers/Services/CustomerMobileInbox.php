<?php

namespace App\Features\Customers\Services;

use App\Features\Customers\Actions\CreateCustomerSupportRequest;
use App\Features\Customers\Models\CustomerSupportRequest;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Models\User;

class CustomerMobileInbox
{
    public function __construct(private readonly CustomerInbox $inbox, private readonly CustomerConversations $conversations) {}

    public function notifications(User $user): array
    {
        $page = $this->inbox->page($user, 'notifications');

        return ['counts' => $page['inboxCounts']] + CustomerMobilePagination::page($page['notifications'], fn ($n) => [
            'uuid' => $n->uuid, 'title' => $n->subject, 'body' => $n->body, 'url' => $n->action_url,
            'occurred_at' => $n->occurred_at?->toIso8601String(), 'read_at' => $n->read_at?->toIso8601String()]);
    }

    public function threads(User $user): array
    {
        $page = $this->inbox->page($user, 'conversations');

        return ['counts' => $page['inboxCounts']] + CustomerMobilePagination::page($page['conversations'], $this->summary(...));
    }

    public function summary(CustomerSupportRequest $thread): array
    {
        return ['uuid' => $thread->uuid, 'subject' => $thread->subject, 'status' => $thread->status,
            'type' => $thread->type, 'last_activity_at' => $thread->last_activity_at?->toIso8601String(),
            'unread' => $thread->latest_staff_message_at && (! $thread->customer_read_at || $thread->customer_read_at->lt($thread->latest_staff_message_at))];
    }

    public function thread(User $user, CustomerSupportRequest $thread): array
    {
        $thread = $this->conversations->page($thread, $user)['conversation'];

        return $this->summary($thread) + ['messages' => $thread->messages->map(fn ($m) => [
            'uuid' => $m->uuid, 'direction' => $m->direction, 'body' => $m->body, 'sent_at' => $m->sent_at?->toIso8601String(),
            'attachment' => $m->attachment ? ['name' => $m->attachment['name'] ?? null,
                'url' => route('api.v1.customer.messages.attachment', $m)] : null])->all()];
    }

    public function create(User $user, array $input): CustomerSupportRequest
    {
        if (! empty($input['order_uuid'])) {
            $input['order_id'] = Order::where('user_id', $user->id)->where('uuid', $input['order_uuid'])->firstOrFail()->id;
        }
        if (! empty($input['entitlement_uuid'])) {
            $input['order_media_entitlement_id'] = OrderMediaEntitlement::where('uuid', $input['entitlement_uuid'])
                ->whereHas('orderItem.order', fn ($q) => $q->where('user_id', $user->id))->firstOrFail()->id;
        }

        return app(CreateCustomerSupportRequest::class)->execute($user, $input);
    }
}
