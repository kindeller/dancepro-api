<?php

namespace App\Features\Customers\Controllers;

use App\Features\Customers\Models\CustomerHelpArticle;
use App\Features\Customers\Models\CustomerSupportRequest;
use App\Features\Customers\Requests\CustomerMobilePageRequest;
use App\Features\Customers\Requests\ReplyCustomerConversationRequest;
use App\Features\Customers\Requests\SaveCustomerHelpFeedbackRequest;
use App\Features\Customers\Requests\StoreMobileSupportRequest;
use App\Features\Customers\Services\CustomerConversations;
use App\Features\Customers\Services\CustomerHelpCentre;
use App\Features\Customers\Services\CustomerMobileInbox;
use App\Features\Customers\Services\CustomerMobileRecommendations;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;

class CustomerMobileInboxController extends Controller
{
    public function notifications(CustomerMobilePageRequest $request, CustomerMobileInbox $inbox)
    {
        return ApiResponse::success('Notifications returned.', $inbox->notifications($request->user()));
    }

    public function threads(CustomerMobilePageRequest $request, CustomerMobileInbox $inbox)
    {
        return ApiResponse::success('Messages returned.', $inbox->threads($request->user()));
    }

    public function thread(CustomerMobilePageRequest $request, CustomerSupportRequest $conversation, CustomerMobileInbox $inbox)
    {
        return ApiResponse::success('Conversation returned.', $inbox->thread($request->user(), $conversation));
    }

    public function store(StoreMobileSupportRequest $request, CustomerMobileInbox $inbox)
    {
        $thread = $inbox->create($request->user(), $request->validated());

        return ApiResponse::success('Message sent to DancePro.', $inbox->thread($request->user(), $thread), 201);
    }

    public function reply(ReplyCustomerConversationRequest $request, CustomerSupportRequest $conversation, CustomerConversations $conversations, CustomerMobileInbox $inbox)
    {
        $conversations->reply($conversation, $request->user(), $request->validated());

        return ApiResponse::success('Reply sent to DancePro.', $inbox->thread($request->user(), $conversation));
    }

    public function help(CustomerMobilePageRequest $request, CustomerHelpCentre $help)
    {
        return ApiResponse::success('Help returned.', ['articles' => $help->articles($request->validated('q', ''), $request->user())->map(fn ($a) => ['uuid' => $a->uuid, 'title' => $a->title, 'category' => $a->category, 'summary' => $a->summary, 'body' => $a->body])->all()]);
    }

    public function feedback(SaveCustomerHelpFeedbackRequest $request, CustomerHelpArticle $article, CustomerHelpCentre $help)
    {
        $help->feedback($article, $request->user(), $request->boolean('helpful'));

        return ApiResponse::success('Thanks for helping us improve this article.');
    }

    public function recommendations(CustomerMobilePageRequest $request, CustomerMobileRecommendations $recommendations)
    {
        return ApiResponse::success('Recommended competition events returned.', $recommendations->events($request->user(), $request->validated('filter', 'all')));
    }

    public function routines(CustomerMobilePageRequest $request, SchedulingEvent $schedulingEvent, CustomerMobileRecommendations $recommendations)
    {
        return ApiResponse::success('Recommended routines returned.', $recommendations->routines($request->user(), $schedulingEvent, $request->validated('filter', 'all')));
    }
}
