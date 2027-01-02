<?php

namespace HuseyinFiliz\Awards\Tests\Integration\Api;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use HuseyinFiliz\Awards\Models\Award;
use PHPUnit\Framework\Attributes\Test;

class AwardApiTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('huseyinfiliz-awards');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            'awards' => [
                ['id' => 1, 'name' => 'Test Award 2025', 'slug' => 'test-award-2025', 'year' => 2025, 'status' => 'active', 'starts_at' => Carbon::now()->subDay(), 'ends_at' => Carbon::now()->addMonth()],
                ['id' => 2, 'name' => 'Draft Award', 'slug' => 'draft-award', 'year' => 2025, 'status' => 'draft', 'starts_at' => Carbon::now(), 'ends_at' => Carbon::now()->addMonth()],
            ],
            'group_permission' => [
                ['group_id' => 3, 'permission' => 'awards.view'],
            ],
        ]);
    }

    #[Test]
    public function guest_cannot_list_awards(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/awards')
        );

        // Flarum returns 403 for permission denied, not 401
        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function user_can_list_awards(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/awards', [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertArrayHasKey('data', $body);
    }

    #[Test]
    public function user_cannot_create_award(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/awards', [
                'authenticatedAs' => 2,
                'json'            => [
                    'data' => [
                        'type'       => 'awards',
                        'attributes' => [
                            'name'   => 'New Award',
                            'slug'   => 'new-award',
                            'year'   => 2025,
                            'status' => 'draft',
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function admin_can_create_award(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/awards', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'awards',
                        'attributes' => [
                            'name'     => 'New Award',
                            'slug'     => 'new-award',
                            'year'     => 2025,
                            'status'   => 'draft',
                            'startsAt' => Carbon::now()->toIso8601String(),
                            'endsAt'   => Carbon::now()->addMonth()->toIso8601String(),
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(201, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('New Award', $body['data']['attributes']['name']);
    }

    #[Test]
    public function admin_can_update_award(): void
    {
        $response = $this->send(
            $this->request('PATCH', '/api/awards/1', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'awards',
                        'attributes' => [
                            'name' => 'Updated Award Name',
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('Updated Award Name', $body['data']['attributes']['name']);
    }

    #[Test]
    public function admin_cannot_persist_an_unknown_status(): void
    {
        foreach (['invalid', ''] as $status) {
            $response = $this->send($this->request('PATCH', '/api/awards/1', [
                'authenticatedAs' => 1,
                'json'            => ['data' => ['type' => 'awards', 'attributes' => ['status' => $status]]],
            ]));

            $this->assertSame(422, $response->getStatusCode());
            $this->assertSame('active', Award::findOrFail(1)->status);
        }
    }

    #[Test]
    public function only_managers_can_publish_results(): void
    {
        $path = '/api/awards/1/publish';
        $denied = $this->send($this->request('POST', $path, ['authenticatedAs' => 2]));
        $this->assertSame(403, $denied->getStatusCode());
        $this->assertSame('active', Award::findOrFail(1)->status);

        $response = $this->send($this->request('POST', $path, ['authenticatedAs' => 1]));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(['data' => [
            'type'       => 'awards',
            'id'         => '1',
            'attributes' => ['status' => 'published', 'isPublished' => true],
        ]], json_decode((string) $response->getBody(), true));
        $this->assertSame('published', Award::findOrFail(1)->status);
    }

    #[Test]
    public function admin_can_delete_award(): void
    {
        $response = $this->send(
            $this->request('DELETE', '/api/awards/2', [
                'authenticatedAs' => 1,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode());

        $this->assertNull(Award::find(2));
    }

    #[Test]
    public function user_can_view_single_award(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/awards/1', [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('Test Award 2025', $body['data']['attributes']['name']);
    }

    #[Test]
    public function creating_award_without_slug_generates_and_deduplicates_slug(): void
    {
        $first = $this->send(
            $this->request('POST', '/api/awards', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'awards',
                        'attributes' => [
                            'name'   => 'Community Choice',
                            'year'   => 2026,
                            'status' => 'draft',
                        ],
                    ],
                ],
            ])
        );
        $this->assertEquals(201, $first->getStatusCode());
        $firstBody = json_decode((string) $first->getBody(), true);
        $this->assertEquals('community-choice-2026', $firstBody['data']['attributes']['slug']);

        $second = $this->send(
            $this->request('POST', '/api/awards', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'awards',
                        'attributes' => [
                            'name'   => 'Community Choice',
                            'year'   => 2026,
                            'status' => 'draft',
                        ],
                    ],
                ],
            ])
        );
        $this->assertEquals(201, $second->getStatusCode());
        $secondBody = json_decode((string) $second->getBody(), true);
        $this->assertEquals('community-choice-2026-2', $secondBody['data']['attributes']['slug']);
    }
}
