<?php

namespace HuseyinFiliz\Awards\Tests\Integration\Api;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use HuseyinFiliz\Awards\Models\Nominee;
use PHPUnit\Framework\Attributes\Test;

class NomineeApiTest extends TestCase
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
                ['id' => 1, 'name' => 'Test Award', 'slug' => 'test-award', 'year' => 2025, 'status' => 'active', 'starts_at' => Carbon::now()->subDay(), 'ends_at' => Carbon::now()->addMonth()],
            ],
            'award_categories' => [
                ['id' => 1, 'award_id' => 1, 'name' => 'Best Category', 'slug' => 'best-category', 'sort_order' => 1],
            ],
            'award_nominees' => [
                ['id' => 1, 'category_id' => 1, 'name' => 'Nominee 1', 'slug' => 'nominee-1', 'sort_order' => 1, 'vote_adjustment' => 0],
                ['id' => 2, 'category_id' => 1, 'name' => 'Nominee 2', 'slug' => 'nominee-2', 'sort_order' => 2, 'vote_adjustment' => 5],
            ],
            'group_permission' => [
                ['group_id' => 3, 'permission' => 'awards.view'],
            ],
        ]);
    }

    #[Test]
    public function user_can_list_nominees(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/award-nominees', [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertArrayHasKey('data', $body);
        $this->assertCount(2, $body['data']);
    }

    #[Test]
    public function user_cannot_create_nominee(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/award-nominees', [
                'authenticatedAs' => 2,
                'json'            => [
                    'data' => [
                        'type'       => 'award-nominees',
                        'attributes' => [
                            'name' => 'New Nominee',
                            'slug' => 'new-nominee',
                        ],
                        'relationships' => [
                            'category' => [
                                'data' => ['type' => 'award-categories', 'id' => '1'],
                            ],
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function admin_can_create_nominee(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/award-nominees', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'award-nominees',
                        'attributes' => [
                            'name'      => 'New Nominee',
                            'slug'      => 'new-nominee',
                            'sortOrder' => 3,
                        ],
                        'relationships' => [
                            'category' => [
                                'data' => ['type' => 'award-categories', 'id' => '1'],
                            ],
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(201, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('New Nominee', $body['data']['attributes']['name']);
    }

    #[Test]
    public function admin_can_update_nominee(): void
    {
        $response = $this->send(
            $this->request('PATCH', '/api/award-nominees/1', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'award-nominees',
                        'attributes' => [
                            'name' => 'Updated Nominee Name',
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('Updated Nominee Name', $body['data']['attributes']['name']);
    }

    #[Test]
    public function admin_can_delete_nominee(): void
    {
        $response = $this->send(
            $this->request('DELETE', '/api/award-nominees/2', [
                'authenticatedAs' => 1,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode());

        $this->assertNull(Nominee::find(2));
    }

    #[Test]
    public function admin_can_adjust_nominee_votes(): void
    {
        $response = $this->send(
            $this->request('PATCH', '/api/award-nominees/1/votes', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'attributes' => [
                            'voteAdjustment' => 10,
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $this->assertEquals(['data' => [
            'type'       => 'award-nominees',
            'id'         => '1',
            'attributes' => ['voteAdjustment' => 10, 'realVoteCount' => 0, 'voteCount' => 10],
        ]], json_decode((string) $response->getBody(), true));

        $nominee = Nominee::find(1);
        $this->assertEquals(10, $nominee->vote_adjustment);
    }

    #[Test]
    public function user_cannot_adjust_nominee_votes(): void
    {
        $response = $this->send(
            $this->request('PATCH', '/api/award-nominees/1/votes', [
                'authenticatedAs' => 2,
                'json'            => [
                    'data' => [
                        'attributes' => [
                            'voteAdjustment' => 10,
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function user_can_view_single_nominee(): void
    {
        $response = $this->send(
            $this->request('GET', '/api/award-nominees/1', [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals('Nominee 1', $body['data']['attributes']['name']);
    }

    #[Test]
    public function creating_nominee_without_slug_generates_slug_from_name(): void
    {
        $response = $this->send(
            $this->request('POST', '/api/award-nominees', [
                'authenticatedAs' => 1,
                'json'            => [
                    'data' => [
                        'type'       => 'award-nominees',
                        'attributes' => [
                            'name'      => 'Awesome Indie Title',
                            'sortOrder' => 4,
                        ],
                        'relationships' => [
                            'category' => [
                                'data' => ['type' => 'award-categories', 'id' => '1'],
                            ],
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(201, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals('awesome-indie-title', $body['data']['attributes']['slug']);
    }
}
