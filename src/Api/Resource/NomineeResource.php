<?php

namespace HuseyinFiliz\Awards\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use HuseyinFiliz\Awards\Api\Endpoint\ManageAward;
use HuseyinFiliz\Awards\Models\Nominee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends Resource\AbstractDatabaseResource<Nominee>
 */
class NomineeResource extends Resource\AbstractDatabaseResource
{
    public function type(): string
    {
        return 'award-nominees';
    }

    public function model(): string
    {
        return Nominee::class;
    }

    public function scope(Builder $query, OriginalContext $context): void
    {
        $query->whereVisibleTo($context->getActor())->withCount('votes');
    }

    public function endpoints(): array
    {
        return [
            ManageAward::make('updateVotes')
                ->route('PATCH', '/{id}/votes')
                ->attributes('voteAdjustment,realVoteCount,voteCount')
                ->action(function (Context $context): Nominee {
                    /** @var Nominee $nominee */
                    $nominee = $context->model;
                    $data = Arr::get($context->request->getParsedBody(), 'data.attributes', []);

                    if (Arr::has($data, 'voteAdjustment')) {
                        $nominee->vote_adjustment = (int) Arr::get($data, 'voteAdjustment');
                        $nominee->save();
                    }

                    return $nominee;
                }),
            Endpoint\Create::make()
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.manage')),
            Endpoint\Update::make()
                ->can('update')
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.manage')),
            Endpoint\Delete::make()
                ->can('delete')
                ->before(function (OriginalContext $context) {
                    $context->getActor()->assertCan('awards.manage');
                }),
            Endpoint\Show::make()
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.view'))
                ->eagerLoad(['category.award'])
                ->eagerLoadWhere('category', fn ($query) => $query->withCount('votes')),
            Endpoint\Index::make()
                ->before(fn (OriginalContext $context) => $context->getActor()->assertCan('awards.view'))
                ->eagerLoad(['category.award'])
                ->eagerLoadWhere('category', fn ($query) => $query->withCount('votes'))
                ->paginate()
                ->defaultSort('sortOrder'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('name')
                ->requiredOnCreate()
                ->minLength(1)
                ->maxLength(255)
                ->writable(),
            Schema\Str::make('description')
                ->writable(),
            Schema\Str::make('slug')
                ->writable(),
            Schema\Str::make('imageUrl')
                ->writable()
                ->nullable()
                ->maxLength(500)
                ->regex('/^https?:\/\/.+/i')
                ->property('image_url'),
            Schema\Str::make('url')
                ->writable()
                ->nullable()
                ->maxLength(1000)
                ->regex('/^https?:\/\/.+/i'),
            Schema\Arr::make('metadata')
                ->writable(),
            Schema\Integer::make('sortOrder')
                ->writable()
                ->property('sort_order'),
            Schema\Integer::make('voteCount')
                ->get(function (Nominee $model, Context $context) {
                    if ($context->getActor()->hasPermission('awards.manage')) {
                        return $model->vote_count;
                    }

                    $award = $model->category->award;
                    if ($award && $award->canShowVotes()) {
                        return $model->vote_count;
                    }

                    return null;
                }),
            Schema\Number::make('votePercentage')
                ->get(function (Nominee $model, Context $context) {
                    $award = $model->category->award;
                    if ($context->getActor()->hasPermission('awards.manage')) {
                        return $model->vote_percentage;
                    }
                    if ($award && $award->canShowVotes()) {
                        return $model->vote_percentage;
                    }

                    return null;
                }),
            Schema\Integer::make('realVoteCount')
                ->visible(fn (Nominee $model, Context $context) => $context->getActor()->hasPermission('awards.manage'))
                ->get(fn (Nominee $model) => $model->real_vote_count),
            Schema\Integer::make('voteAdjustment')
                ->visible(fn (Nominee $model, Context $context) => $context->getActor()->hasPermission('awards.manage'))
                ->get(fn (Nominee $model) => $model->vote_adjustment ?? 0),

            Schema\Relationship\ToOne::make('category')
                ->includable()
                ->writable()
                ->type('award-categories'),
        ];
    }

    public function creating(object $model, OriginalContext $context): ?object
    {
        /** @var Nominee $model */
        if (empty($model->slug)) {
            $model->slug = Str::slug($model->name) ?: 'nominee';
        }

        return $model;
    }

    public function updating(object $model, OriginalContext $context): ?object
    {
        /** @var Nominee $model */
        if ($model->isDirty('slug') && empty($model->slug)) {
            $model->slug = Str::slug($model->name) ?: 'nominee';
        }

        return $model;
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('sortOrder')->column('sort_order'),
        ];
    }
}
