<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\ActionFailure;
use AIArmada\AffiliateNetwork\Data\PostbackEventType;
use App\Services\AffiliateDashboardService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class CreatorPostbacksPage extends Component
{
    use WithPagination;

    /**
     * @var list<string>
     */
    private const URL_MACROS = [
        '{leg_id}',
        '{offer_id}',
        '{link_code}',
        '{external_reference}',
        '{event_type}',
        '{status}',
        '{revenue_minor}',
        '{commission_minor}',
        '{payout_minor}',
        '{currency}',
        '{sub1}',
        '{sub2}',
        '{sub3}',
        '{coupon_code}',
    ];

    public string $endpointOfferId = '';

    public string $urlTemplate = '';

    public string $httpMethod = 'POST';

    /** @var array<int, string> */
    public array $events = [];

    public string $signingSecret = '';

    public ?string $message = null;

    public ?string $error = null;

    public function saveEndpoint(AffiliateDashboardService $dashboard): void
    {
        $this->resetFeedback();

        $this->validate([
            'endpointOfferId' => ['nullable', 'string', 'max:36'],
            'urlTemplate' => ['required', 'string', 'max:2048', 'regex:/^https?:\/\//i'],
            'httpMethod' => ['required', Rule::in(['GET', 'POST'])],
            'events' => ['required', 'array', 'min:1', 'max:'.count(PostbackEventType::cases())],
            'events.*' => [Rule::enum(PostbackEventType::class)],
            'signingSecret' => ['nullable', 'string', 'max:255'],
        ]);

        $unknownMacro = $this->unknownMacro();

        if ($unknownMacro !== null) {
            $this->addError('urlTemplate', "Unknown macro {$unknownMacro} in the postback URL template.");

            return;
        }

        try {
            $dashboard->createPostbackEndpoint($this->affiliateId(), [
                'offer_id' => $this->endpointOfferId !== '' ? $this->endpointOfferId : null,
                'url_template' => $this->urlTemplate,
                'http_method' => $this->httpMethod,
                'events' => $this->events,
                'signing_secret' => $this->signingSecret !== '' ? $this->signingSecret : null,
            ]);

            $this->resetPage();
            $this->urlTemplate = '';
            $this->signingSecret = '';
            $this->endpointOfferId = '';
            $this->events = [];
            $this->message = 'Postback endpoint saved. New conversion events will be delivered to it.';
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function deleteEndpoint(string $endpointId, AffiliateDashboardService $dashboard): void
    {
        $this->resetFeedback();

        try {
            $dashboard->deletePostbackEndpoint($this->affiliateId(), $endpointId);
            $this->resetPage();
            $this->message = 'Postback endpoint deleted.';
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->error = ActionFailure::message($exception);
        }
    }

    public function render(): mixed
    {
        $dashboard = app(AffiliateDashboardService::class);
        $affiliateId = $this->affiliateId();

        $offers = $dashboard->approvedPostbackOffers($affiliateId);
        $endpoints = $dashboard->paginatePostbackEndpoints($affiliateId);

        return view('livewire.creator-postbacks-page', [
            'endpoints' => $endpoints,
            'endpointOffers' => $dashboard->postbackEndpointOffers($affiliateId, $endpoints->getCollection()),
            'deliveries' => $dashboard->postbackDeliveries($affiliateId),
            'offers' => $offers,
            'eventTypes' => PostbackEventType::cases(),
            'urlMacros' => self::URL_MACROS,
        ])->layout('layouts.app');
    }

    private function unknownMacro(): ?string
    {
        preg_match_all('/\{[a-z0-9_]+\}/i', $this->urlTemplate, $matches);

        $unknown = array_values(array_diff(array_unique($matches[0] ?? []), self::URL_MACROS));

        return $unknown[0] ?? null;
    }

    private function affiliateId(): string
    {
        return (string) Auth::user()->getKey();
    }

    private function resetFeedback(): void
    {
        $this->message = null;
        $this->error = null;
    }
}
