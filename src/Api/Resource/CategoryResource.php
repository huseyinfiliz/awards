<?php

namespace HuseyinFiliz\Awards\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use HuseyinFiliz\Awards\Models\Category;
use HuseyinFiliz\Awards\Models\OtherSuggestion;
use HuseyinFiliz\Awards\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends Resource\AbstractDatabaseResource<Category>
 */
class CategoryResource extends Resource\AbstractDatabaseResource
{
    /**
     * Request/serialization-scoped cache to avoid stale reads in long-lived workers
     * and repeated queries when a user has no votes or suggestions yet.
     *
     * @var \WeakMap<object, array<int, array{votes: array<int, list<int>>, suggestions: array<int, int>}>>|null
     */
    protected ?\WeakMap $requestCache = null;

    public function type(): string
    {
        return 'award-categories';
    }

    public function model(): string
    {
        return Category::class;
    }

    public function scope(Builder $query, OriginalContext $context): void
    {
        $actor = $context->getActor();
        $query->whereVisibleTo($actor);

        if ($actor->hasPermission('awards.manage')) {
            $query->withCount('pendingSuggestions');
        }
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()
                ->before(function (OriginalContext $context) {
                    $context->getActor()->assertCan('awards.manage');
                    $attrs = (array) ($context->body()['data']['attributes'] ?? []);

                    if (empty($attrs['slug'] ?? '')) {
                        $context->body = array_merge($context->body(), [
                            'data' => array_merge($context->body()['data'] ?? [], [
                                'attributes' => array_merge($attrs, [
                                    'slug' => Str::slug($attrs['name'] ?? ''),
                                ]),
                            ]),
                        ]);
                    }
                }),
            Endpoint\Update::make()
                ->can('update')
                ->before(function (OriginalContext $context) {
                    $context->getActor()->assertCan('awards.manage');
                    $attrs = (array) ($context->body()['data']['attributes'] ?? []);

                    if (array_key_exists('slug', $attrs) && empty($attrs['slug'])) {
                        $model = $context->model;
                        $context->body = array_merge($context->body(), [
                            'data' => array_merge($context->body()['data'] ?? [], [
                                'attributes' => array_merge($attrs, [
                                    'slug' => Str::slug($model->name),
                                ]),
                            ]),
                        ]);
                    }
                }),
            Endpoint\Delete::make()
                ->can('delete')
                ->before(function (OriginalContext $context) {
                    $context->getActor()->assertCan('awards.manage');
                }),
            Endpoint\Show::make()
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.view'))
                ->defaultInclude(['nominees'])
                ->eagerLoad(['award']),
            Endpoint\Index::make()
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.view'))
                ->eagerLoad(['award'])
                ->paginate()
                ->defaultSort('sortOrder'),
        ];
    }

    /**
     * @return array{votes: array<int, list<int>>, suggestions: array<int, int>}
     */
    protected function getUserCache(Context $context, int $userId): array
    {
        $this->requestCache ??= new \WeakMap();
        $scope = $context->serializer ?? $context->request;
        $entries = $this->requestCache[$scope] ?? [];

        if (!array_key_exists($userId, $entries)) {
            /** @var array<int, list<int>> $votesByCategory */
            $votesByCategory = [];
            $votes = Vote::where('user_id', $userId)
                ->select('category_id', 'nominee_id')
                ->get();

            foreach ($votes as $vote) {
                $votesByCategory[(int) $vote->category_id][] = (int) $vote->nominee_id;
            }

            /** @var array<int, int> $suggestionsByCategory */
            $suggestionsByCategory = [];
            $suggestions = OtherSuggestion::where('user_id', $userId)
                ->where('status', 'pending')
                ->select('category_id')
                ->get()
                ->groupBy('category_id');

            foreach ($suggestions as $catId => $items) {
                $suggestionsByCategory[(int) $catId] = $items->count();
            }

            $entries[$userId] = [
                'votes'       => $votesByCategory,
                'suggestions' => $suggestionsByCategory,
            ];
            $this->requestCache[$scope] = $entries;
        }

        return $entries[$userId];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('name')
                ->requiredOnCreate()
                ->minLength(1)
                ->maxLength(255)
                ->writable(),
            Schema\Str::make('slug')
                ->writable(),
            Schema\Str::make('description')
                ->writable(),
            Schema\Integer::make('sortOrder')
                ->writable()
                ->property('sort_order'),
            Schema\Integer::make('voteCount')
                ->get(fn (Category $model) => $model->total_votes),
            Schema\Integer::make('nomineeCount')
                ->get(fn (Category $model) => $model->nominee_count),
            Schema\Boolean::make('allowOther')
                ->writable()
                ->property('allow_other'),
            Schema\Integer::make('pendingSuggestionsCount')
                ->visible(fn (Category $model, Context $context) => $context->getActor()->hasPermission('awards.manage'))
                ->get(fn (Category $model) => $model->pending_suggestions_count ?? $model->pendingSuggestions()->count()),
            Schema\Integer::make('userPendingSuggestionsCount')
                ->get(function (Category $model, Context $context) {
                    $actor = $context->getActor();
                    if (!$actor->id) {
                        return 0;
                    }

                    return $this->getUserCache($context, $actor->id)['suggestions'][$model->id] ?? 0;
                }),
            Schema\Arr::make('userVoteIds')
                ->get(function (Category $model, Context $context) {
                    $actor = $context->getActor();
                    if (!$actor->id) {
                        return [];
                    }

                    return $this->getUserCache($context, $actor->id)['votes'][$model->id] ?? [];
                }),

            Schema\Relationship\ToOne::make('award')
                ->includable()
                ->writable()
                ->type('awards'),
            Schema\Relationship\ToMany::make('nominees')
                ->includable()
                ->type('award-nominees'),
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('sortOrder', 'sort_order'),
        ];
    }
}
