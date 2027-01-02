<?php

namespace HuseyinFiliz\Awards\Tests\Integration\Api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use HuseyinFiliz\Awards\Models\Category;
use HuseyinFiliz\Awards\Models\Nominee;
use PHPUnit\Framework\Attributes\Test;

class NomineeQueryTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('huseyinfiliz-awards');
        $this->prepareDatabase([
            User::class        => [$this->normalUser()],
            'awards'           => [['id' => 1, 'name' => 'Visible', 'slug' => 'visible', 'status' => 'active', 'show_live_votes' => true]],
            'award_categories' => [['id' => 1, 'award_id' => 1, 'name' => 'Category', 'slug' => 'category']],
            'award_nominees'   => [
                ['id' => 1, 'category_id' => 1, 'name' => 'Adjusted', 'slug' => 'adjusted', 'vote_adjustment' => 1],
                ['id' => 2, 'category_id' => 1, 'name' => 'Unadjusted', 'slug' => 'unadjusted'],
            ],
            'award_votes' => [
                ['category_id' => 1, 'nominee_id' => 1, 'user_id' => 1],
                ['category_id' => 1, 'nominee_id' => 2, 'user_id' => 2],
            ],
            'group_permission' => [
                ['group_id' => 3, 'permission' => 'awards.view'],
                ['group_id' => 3, 'permission' => 'awards.vote'],
            ],
        ]);
    }

    #[Test]
    public function preloaded_counts_preserve_adjustments_percentages_and_private_fields(): void
    {
        foreach ([1, 2] as $actor) {
            $response = $this->send($this->request('GET', '/api/award-nominees?filter[category]=1', ['authenticatedAs' => $actor]));
            $this->assertEquals(200, $response->getStatusCode());
            $items = collect(json_decode((string) $response->getBody(), true)['data'])->keyBy('id');
            $adjusted = $items['1']['attributes'];
            $this->assertEquals(2, $adjusted['voteCount']);
            $this->assertEquals(100, $adjusted['votePercentage']);
            $this->assertEquals(1, $items['2']['attributes']['voteCount']);
            $this->assertEquals(50, $items['2']['attributes']['votePercentage']);
            if ($actor === 1) {
                $this->assertEquals(1, $adjusted['realVoteCount']);
                $this->assertEquals(1, $adjusted['voteAdjustment']);
            } else {
                $this->assertArrayNotHasKey('realVoteCount', $adjusted);
                $this->assertArrayNotHasKey('voteAdjustment', $adjusted);
            }
        }
    }

    #[Test]
    public function nominee_list_query_count_does_not_grow_per_nominee(): void
    {
        $db = $this->database();
        $queryCounts = [];
        foreach ([2, 18] as $size) {
            if ($size > 2) {
                foreach (range(3, $size) as $id) {
                    Nominee::create(['category_id' => 1, 'name' => 'Nominee '.$id, 'slug' => 'nominee-'.$id]);
                }
            }
            $db->enableQueryLog();
            $db->flushQueryLog();
            $response = $this->send($this->request('GET', '/api/award-nominees?filter[category]=1&page[limit]=50', ['authenticatedAs' => 1]));
            $queries = $db->getQueryLog();
            $db->disableQueryLog();
            $db->flushQueryLog();
            $this->assertEquals(200, $response->getStatusCode());
            $this->assertCount($size, json_decode((string) $response->getBody(), true)['data']);
            $individualCounts = array_filter($queries, fn ($query) => str_starts_with(strtolower($query['query']), 'select count(') && str_contains($query['query'], 'award_votes') && str_contains($query['query'], 'nominee_id'));
            $this->assertCount(0, $individualCounts);
            $queryCounts[] = count($queries);
        }
        $this->assertLessThanOrEqual($queryCounts[0] + 2, $queryCounts[1]);
    }

    #[Test]
    public function nominee_show_returns_expected_vote_metrics(): void
    {
        $response = $this->send($this->request('GET', '/api/award-nominees/1', ['authenticatedAs' => 2]));
        $this->assertEquals(200, $response->getStatusCode());

        $attrs = json_decode((string) $response->getBody(), true)['data']['attributes'];
        $this->assertEquals(2, $attrs['voteCount']);
        $this->assertEquals(100, $attrs['votePercentage']);
    }

    #[Test]
    public function category_index_loads_counts_without_individual_queries(): void
    {
        $db = $this->database();
        $empty = Category::create(['award_id' => 1, 'name' => 'Empty', 'slug' => 'empty']);

        foreach ([1, 2] as $actor) {
            $db->flushQueryLog();
            $db->enableQueryLog();
            $response = $this->send($this->request('GET', '/api/award-categories', ['authenticatedAs' => $actor]));
            $db->disableQueryLog();

            $this->assertSame(200, $response->getStatusCode());
            $items = collect(json_decode((string) $response->getBody(), true)['data'])->keyBy('id');
            foreach (['nomineeCount', 'voteCount'] as $field) {
                $this->assertSame(2, $items[1]['attributes'][$field]);
                $this->assertSame(0, $items[$empty->id]['attributes'][$field]);
            }

            foreach ($db->getQueryLog() as $query) {
                $this->assertDoesNotMatchRegularExpression('/^select count\(.*? from ["`]?award_(nominees|votes)\b/i', $query['query']);
            }
        }
    }

    #[Test]
    public function category_user_cache_refreshes_between_requests_for_same_user(): void
    {
        $first = $this->send($this->request('GET', '/api/award-categories?filter[award]=1', ['authenticatedAs' => 2]));
        $this->assertEquals(200, $first->getStatusCode());
        $firstVotes = json_decode((string) $first->getBody(), true)['data'][0]['attributes']['userVoteIds'];
        $this->assertEquals([2], $firstVotes);

        $voteResponse = $this->send($this->request('POST', '/api/award-votes', [
            'authenticatedAs' => 2,
            'json'            => [
                'data' => [
                    'type'       => 'award-votes',
                    'attributes' => [
                        'nomineeId'  => 1,
                        'categoryId' => 1,
                    ],
                ],
            ],
        ]));
        $this->assertEquals(201, $voteResponse->getStatusCode());

        $second = $this->send($this->request('GET', '/api/award-categories?filter[award]=1', ['authenticatedAs' => 2]));
        $this->assertEquals(200, $second->getStatusCode());
        $secondVotes = json_decode((string) $second->getBody(), true)['data'][0]['attributes']['userVoteIds'];
        $this->assertEquals([1], $secondVotes);
    }

    #[Test]
    public function category_list_query_count_does_not_grow_per_category_with_empty_user_state(): void
    {
        $db = $this->database();
        $db->table('award_votes')->delete();
        $queryCounts = [];

        foreach ([1, 8] as $size) {
            if ($size > 1) {
                foreach (range(2, $size) as $id) {
                    Category::create(['award_id' => 1, 'name' => 'Category '.$id, 'slug' => 'category-'.$id]);
                }
            }

            $db->enableQueryLog();
            $db->flushQueryLog();
            $response = $this->send($this->request('GET', '/api/award-categories?filter[award]=1&page[limit]=50', ['authenticatedAs' => 1]));
            $queries = $db->getQueryLog();
            $db->disableQueryLog();
            $db->flushQueryLog();

            $this->assertEquals(200, $response->getStatusCode());
            $this->assertCount($size, json_decode((string) $response->getBody(), true)['data']);
            $queryCounts[] = count($queries);
        }

        $this->assertLessThanOrEqual($queryCounts[0] + 2, $queryCounts[1]);
    }
}
