<?php

namespace HuseyinFiliz\Awards\Api\Endpoint;

use Flarum\Api\Context;
use Flarum\Api\Endpoint\Endpoint;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Tobyz\JsonApiServer\Context as OriginalContext;

class ManageAward extends Endpoint
{
    /** @param Context $context */
    public function handle(OriginalContext $context): ?ResponseInterface
    {
        // Check permission before the endpoint looks up the requested model.
        $context->getActor()->assertCan('awards.manage');

        return parent::handle($context);
    }

    public function attributes(string $attributes): static
    {
        return $this->response(function (Context $context, object $model) use ($attributes) {
            // Serialize only the original fields and preserve the existing JSON envelope.
            $request = $context->request->withQueryParams([
                'fields' => [$context->collection->name() => $attributes],
            ]);
            $document = $this->showResource($context->withRequest($request), $model);
            unset($document['data']['links']);

            return new JsonResponse($document);
        });
    }
}
