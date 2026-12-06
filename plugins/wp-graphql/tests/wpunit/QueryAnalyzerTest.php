<?php

use WPGraphQL\Utils\QueryAnalyzer;

class QueryAnalyzerTest extends \Tests\WPGraphQL\TestCase\WPGraphQLTestCase {

	public $post_id;

	public function _setUp(): void {
		parent::_setUp();

		$this->post_id = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'test post',
			]
		);

		WPGraphQL::clear_schema();
	}

	public function _tearDown(): void {
		wp_delete_post( $this->post_id, true );

		parent::_tearDown();
	}

	/**
	 * Sets the query analyzer setting. If null is passed, the setting is unset.
	 */
	protected function toggle_query_analyzer( ?bool $toggle ): void {
		$settings = get_option( 'graphql_general_settings', [] );

		// Unset the setting if null is passed
		if ( null === $toggle ) {
			unset( $settings['query_analyzer_enabled'] );
			update_option( 'graphql_general_settings', $settings );
			return;
		}

		$settings['query_analyzer_enabled'] = $toggle === true ? 'on' : 'off';

		update_option( 'graphql_general_settings', $settings );
	}

	public function testEnableQueryAnalyzer(): void {
		// Unset GraphQL Debugging.
		add_filter( 'graphql_debug_enabled', '__return_false' );

		$query = '{ posts { nodes { id, title } } }';

		/** Test with Query Analyzer toggled on */
		$this->toggle_query_analyzer( true );
		$actual = QueryAnalyzer::is_enabled();
		$this->assertTrue( $actual, 'Query Analyzer should be enabled when turned "on"' );

		$request         = graphql( [ 'query' => $query ], true );
		$actual_response = $request->execute();
		$actual_analyzer = $request->get_query_analyzer();

		$this->assertTrue( $actual_analyzer->is_enabled(), 'Query Analyzer should be enabled when turned "on"' );
		$this->assertTrue( $actual_analyzer->is_enabled_for_query(), 'Query Analyzer should be enabled for query when turned "on"' );
		$this->assertArrayNotHasKey( 'queryAnalyzer', $actual_response['extensions'], 'There should be no extension output if GraphQL debugging is disabled ' );

		/** Test with Query Analyzer toggled off */
		$this->toggle_query_analyzer( false );
		$actual = QueryAnalyzer::is_enabled();
		$this->assertFalse( $actual, 'Query Analyzer should be disabled when turned "off".' );

		$request         = graphql( [ 'query' => $query ], true );
		$actual_response = $request->execute();
		$actual_analyzer = $request->get_query_analyzer();

		$this->assertFalse( $actual_analyzer->is_enabled(), 'Query Analyzer should be disabled when turned "off"' );
		$this->assertFalse( $actual_analyzer->is_enabled_for_query(), 'Query Analyzer should be disabled for query when turned "off"' );
		$this->assertArrayNotHasKey( 'queryAnalyzer', $actual_response['extensions'], 'There should be no extension output if GraphQL debugging is disabled ' );

		/** Test with GraphQL Debugging Enabled */
		add_filter( 'graphql_debug_enabled', '__return_true' );
		$actual = QueryAnalyzer::is_enabled();
		$this->assertTrue( $actual, 'Query Analyzer should be enabled when the "graphql_debug_enabled" filter is set to true.' );

		$request         = graphql( [ 'query' => $query ], true );
		$actual_response = $request->execute();
		$actual_analyzer = $request->get_query_analyzer();

		$this->assertTrue( $actual_analyzer->is_enabled(), 'Query Analyzer should be enabled when GraphQL Debugging is on' );
		$this->assertTrue( $actual_analyzer->is_enabled_for_query(), 'Query Analyzer should be enabled for query when GraphQL Debugging is on' );
		$this->assertNotEmpty( $actual_response['extensions']['queryAnalyzer'], 'There should be extension output if GraphQL debugging and Query Analyzer are enabled.' );

		// Clean up
		$this->toggle_query_analyzer( null );
		remove_filter( 'graphql_debug_enabled', '__return_true' );
		remove_filter( 'graphql_debug_enabled', '__return_false' );
	}

	public function testListTypes() {

		$query = '{ posts { nodes { id, title } } }';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null
		$this->assertEmpty( $request->get_query_analyzer()->get_list_types() );

		// execute the query
		$request->execute();

		// get the list types that were generated during execution
		$list_types = $request->get_query_analyzer()->get_list_types();

		codecept_debug( $list_types );

		// Assert the expected list types are returned
		$this->assertEqualSets( [ 'list:post' ], $list_types );
	}

	public function testListModels() {
		$query = '{ posts { nodes { id, title } } }';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null (no nodes have loaded)
		$this->assertEmpty( $request->get_query_analyzer()->get_runtime_nodes() );

		// execute the request
		$request->execute();

		$nodes = $request->get_query_analyzer()->get_runtime_nodes();

		$node_id = \GraphQLRelay\Relay::toGlobalId( 'post', $this->post_id );

		$this->assertEqualSets( [ $node_id ], $nodes );
	}

	public function testQueryTypes() {

		$query = '{ posts { nodes { id, title } } }';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null
		$this->assertEmpty( $request->get_query_analyzer()->get_query_types() );

		// Execute the request
		$request->execute();

		$types = $request->get_query_analyzer()->get_query_types();
		$this->assertEqualSets( [ 'rootquery', 'rootquerytopostconnection', 'post' ], $types );
	}

	public function testQueryForListOfNonNodeInterfaceTypesDoesntAddKeys() {

		// types that do not implement the "Node" interface shouldn't be tracked as keys
		// in the Query Analyzer

		add_action(
			'graphql_register_types',
			static function () {
				register_graphql_interface_type(
					'TestInterface',
					[
						'eagerlyLoadType' => true,
						'fields'          => [
							'test' => [
								'type' => 'String',
							],
						],
						'resolveType'     => static function () {
							return 'TestType';
						},
					]
				);

				register_graphql_object_type(
					'TestType',
					[
						'eagerlyLoadType' => true,
						'interfaces'      => [ 'TestInterface' ],
						'fields'          => [
							'test' => [
								'type' => 'String',
							],
						],
					]
				);

				register_graphql_field(
					'Post',
					'testField',
					[
						'type'    => [ 'list_of' => 'TestInterface' ],
						'resolve' => static function () {
							return [
								[
									'test' => 'value',
								],
								[
									'test' => 'value',
								],
							];
						},
					]
				);
			}
		);

		$query = '
		{
			posts {
				nodes {
					testField {
						test
					}
				}
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		$request->execute();

		$list_types = $request->get_query_analyzer()->get_list_types();

		codecept_debug( $list_types );
		$keys_array = $list_types;
		codecept_debug( $list_types );

		$this->assertNotContains( 'list:testinterface', $list_types );
		$this->assertNotContains( 'list:testtype', $list_types );
		$this->assertContains( 'list:post', $list_types );
	}

	/**
	 * @see: https://github.com/wp-graphql/wp-graphql/issues/2711
	 * @return void
	 */
	public function testQueryOneToOneConnectionNodesNotShownInListTypes() {

		$query = '
		{
			tags {
				edges {
					node {
						id
					}
				}
			}
			posts {
				nodes {
					id
					title
					author {
						node {
							name
						}
					}
					featuredImage {
						node {
							sourceUrl
						}
					}
				}
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null
		$this->assertEmpty( $request->get_query_analyzer()->get_list_types() );

		// Execute the request
		$request->execute();

		$types = $request->get_query_analyzer()->get_list_types();
		codecept_debug( $types );
		$this->assertContains( 'list:post', $types );
		$this->assertContains( 'list:tag', $types );

		// the author and media item were queried as part of one-to-one
		// connections and should not be output as lists
		$this->assertNotContains( 'list:mediaitem', $types );
		$this->assertNotContains( 'list:user', $types );
	}

	/**
	 * @see: https://github.com/wp-graphql/wp-graphql/issues/2711
	 * @return void
	 */
	public function testQueryContentNodesReturnsListOfDifferentTypes() {

		$query = '
		{
			contentNodes {
				nodes {
					id
					title
					author {
						node {
							name
						}
					}
				}
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null
		$this->assertEmpty( $request->get_query_analyzer()->get_list_types() );

		// Execute the request
		$request->execute();

		$types = $request->get_query_analyzer()->get_list_types();
		codecept_debug( $types );

		// querying for a list of content nodes means that
		// any Type that can be a content node needs to be tagged
		// as it could impact the cache invalidation if a new type
		// of any of the possible types is published
		$this->assertContains( 'list:post', $types );
		$this->assertContains( 'list:page', $types );
		$this->assertContains( 'list:mediaitem', $types );

		// the author was queried as part of one-to-one
		// connection and should not be output as list:user
		$this->assertNotContains( 'list:user', $types );
	}

	public function testNestedConnectionDoesNotShowInListTypes() {

		$query = '
		query getCategory( $id: ID! $postId: ID! ) {
			category( id: $id idType: DATABASE_ID ) {
				name
				posts {
					nodes {
						 id
						 title
					}
				}
			}
			post (id: $postId idType: DATABASE_ID ) {
				title
				categories {
					nodes {
						id
						name
					}
				}
			}
			pages {
				nodes {
					id
					title
				}
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		// before execution, this should be null
		$this->assertEmpty( $request->get_query_analyzer()->get_list_types() );

		// Execute the request
		$request->execute();

		$types = $request->get_query_analyzer()->get_list_types();
		codecept_debug( $types );

		// this query queried for a list of posts and categories as nested connections
		// so they shouldn't be tracked, only the root list (for list:page) should be tracked
		$this->assertNotContains( 'list:post', $types );
		$this->assertNotContains( 'list:category', $types );
		$this->assertContains( 'list:page', $types );

		$this->assertSame( [ 'list:page' ], $types );
	}

	public function testNonNullListOfNonNullPostMapsToListOfPosts() {

		register_graphql_field(
			'RootQuery',
			'listOfThing',
			[
				'type' => [
					'non_null' => [
						'list_of' => [
							'non_null' => 'Post',
						],
					],
				],
			]
		);

		$query = '
		{
			listOfThing {
				__typename
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		$request->execute();

		$types = $request->get_query_analyzer()->get_list_types();

		$this->assertContains( 'list:post', $types );
	}

	public function testListOfNonNullPostMapsToListOfPosts() {

		register_graphql_field(
			'RootQuery',
			'listOfThing',
			[
				'type' => [
					'list_of' => [
						'non_null' => 'Post',
					],
				],
			]
		);

		$query = '
		{
			listOfThing {
				__typename
			}
		}
		';

		$request = graphql(
			[
				'query' => $query,
			],
			true
		);

		$request->execute();

		$types = $request->get_query_analyzer()->get_list_types();

		$this->assertContains( 'list:post', $types );
	}

	public function testNodeIdsAreInQueryAnalyzerWhenLoadManyIsUsed() {

		$post_id_1 = $this->factory()->post->create();
		$post_id_2 = $this->factory()->post->create();
		register_graphql_field(
			'RootQuery',
			'testLoadmany',
			[
				'type'    => [ 'list_of' => 'Post' ],
				'resolve' => static function ( $source, $args, $context, $info ) use ( $post_id_1, $post_id_2 ) {
					$post_ids = [ $post_id_1, $post_id_2 ];
					return $context->get_loader( 'post' )->load_many( $post_ids );
				},
			]
		);

		$query = '
		query TestLoadMany {
		  testLoadmany {
		    databaseId
		  }
		}
		';

		$request = $this->graphql( [ 'query' => $query ], true );
		$actual  = $request->execute();

		codecept_debug(
			[
				'actual' => $actual,
			]
		);

		self::assertQuerySuccessful(
			$actual,
			[
				$this->expectedObject(
					'testLoadmany',
					[
						'databaseId' => $post_id_1,
					]
				),
				$this->expectedObject(
					'testLoadmany',
					[
						'databaseId' => $post_id_2,
					]
				),
			]
		);

		$node_ids = $request->get_query_analyzer()->get_runtime_nodes();

		codecept_debug( $node_ids );

		$this->assertNotEmpty( $node_ids );
		$this->assertContains( \GraphQLRelay\Relay::toGlobalId( 'post', $post_id_1 ), $node_ids );
		$this->assertContains( \GraphQLRelay\Relay::toGlobalId( 'post', $post_id_2 ), $node_ids );
	}

	/**
	 * Registers an `event` post type of the given kind, with two object types that are only
	 * reachable through `graphql_resolve_type` (they are not eagerly loaded, so they are not
	 * in the schema's possible types).
	 *
	 * @param 'interface'|'union' $kind The graphql_kind of the post type.
	 *
	 * @return int[] IDs of two published events.
	 */
	protected function register_event_post_type( string $kind ): array {
		$args = [
			'public'               => true,
			'show_in_graphql'      => true,
			'graphql_single_name'  => 'event',
			'graphql_plural_name'  => 'events',
			'graphql_kind'         => $kind,
			'graphql_resolve_type' => static function ( $post ) {
				return 'virtual' === get_post_meta( $post->ID, 'event_kind', true ) ? 'VirtualEvent' : 'InPersonEvent';
			},
		];

		if ( 'union' === $kind ) {
			$args['graphql_union_types'] = [ 'InPersonEvent', 'VirtualEvent' ];
		}

		register_post_type( 'event', $args );

		$interfaces = 'interface' === $kind ? [ 'event' ] : [ 'ContentNode' ];

		add_action(
			'graphql_register_types',
			static function () use ( $interfaces ) {
				register_graphql_object_type(
					'InPersonEvent',
					[
						'interfaces' => $interfaces,
						'fields'     => [
							'venue' => [ 'type' => 'String' ],
						],
					]
				);
				register_graphql_object_type(
					'VirtualEvent',
					[
						'interfaces' => $interfaces,
						'fields'     => [
							'url' => [ 'type' => 'String' ],
						],
					]
				);
			}
		);

		$ids = [
			self::factory()->post->create(
				[
					'post_type'   => 'event',
					'post_status' => 'publish',
					'post_title'  => 'E1',
					'meta_input'  => [ 'event_kind' => 'in_person' ],
				]
			),
			self::factory()->post->create(
				[
					'post_type'   => 'event',
					'post_status' => 'publish',
					'post_title'  => 'E2',
					'meta_input'  => [ 'event_kind' => 'virtual' ],
				]
			),
		];

		WPGraphQL::clear_schema();

		return $ids;
	}

	protected function unregister_event_post_type(): void {
		unregister_post_type( 'event' );
		WPGraphQL::clear_schema();
	}

	/**
	 * Regression test for #4785: a connection to a post type registered as an interface gets
	 * no `list:` key, because its object types are not in the schema's possible types.
	 */
	public function testInterfacePostTypeConnectionHasListKeyAndNodes() {
		$ids = $this->register_event_post_type( 'interface' );

		$request = graphql( [ 'query' => '{ events { nodes { __typename databaseId } } }' ], true );
		$actual  = $request->execute();

		$this->assertArrayNotHasKey( 'errors', $actual );
		$this->assertCount( 2, $actual['data']['events']['nodes'] );

		$this->assertContains( 'list:event', $request->get_query_analyzer()->get_list_types() );

		$nodes = $request->get_query_analyzer()->get_runtime_nodes();
		foreach ( $ids as $id ) {
			$this->assertContains( \GraphQLRelay\Relay::toGlobalId( 'post', $id ), $nodes );
		}

		$this->unregister_event_post_type();
	}

	/**
	 * Regression test for #4785: querying the interface post type through `contentNodes` still
	 * tags the query with the post type's list key.
	 */
	public function testInterfacePostTypeViaContentNodesHasListKey() {
		$this->register_event_post_type( 'interface' );

		$request = graphql( [ 'query' => '{ contentNodes( where: { contentTypes: [ EVENT ] } ) { nodes { id } } }' ], true );
		$actual  = $request->execute();

		$this->assertArrayNotHasKey( 'errors', $actual );
		$this->assertContains( 'list:event', $request->get_query_analyzer()->get_list_types() );

		$this->unregister_event_post_type();
	}

	/**
	 * Regression test for #4785: the same for a post type registered as a union.
	 */
	public function testUnionPostTypeConnectionHasListKeyAndNodes() {
		$ids = $this->register_event_post_type( 'union' );

		$request = graphql( [ 'query' => '{ events { nodes { __typename } } }' ], true );
		$actual  = $request->execute();

		$this->assertArrayNotHasKey( 'errors', $actual );
		$this->assertCount( 2, $actual['data']['events']['nodes'] );

		$this->assertContains( 'list:event', $request->get_query_analyzer()->get_list_types() );

		$nodes = $request->get_query_analyzer()->get_runtime_nodes();
		foreach ( $ids as $id ) {
			$this->assertContains( \GraphQLRelay\Relay::toGlobalId( 'post', $id ), $nodes );
		}

		$this->unregister_event_post_type();
	}

	/**
	 * When an object type of an interface post type is also in the schema (e.g. another field
	 * references it), the keys that were already emitted stay, and the post type's key is added.
	 */
	public function testInterfacePostTypeKeepsPossibleTypeKeysAndAddsPostTypeKey() {
		$this->register_event_post_type( 'interface' );

		add_action(
			'graphql_register_types',
			static function () {
				register_graphql_field(
					'RootQuery',
					'featuredEvent',
					[
						'type'    => 'InPersonEvent',
						'resolve' => static function () {
							return null;
						},
					]
				);
			}
		);
		WPGraphQL::clear_schema();

		$request = graphql( [ 'query' => '{ events { nodes { __typename } } }' ], true );
		$request->execute();

		$list_types = $request->get_query_analyzer()->get_list_types();

		$this->assertContains( 'list:inpersonevent', $list_types );
		$this->assertContains( 'list:event', $list_types );

		$this->unregister_event_post_type();
	}

	/**
	 * Regression guard for #4785: a connection to a regular post type keeps exactly its own key.
	 */
	public function testObjectPostTypeListKeysAreUnchangedWithInterfacePostType() {
		$this->register_event_post_type( 'interface' );

		$request = graphql( [ 'query' => '{ posts { nodes { id } } }' ], true );
		$request->execute();

		$this->assertEqualSets( [ 'list:post' ], $request->get_query_analyzer()->get_list_types() );

		$this->unregister_event_post_type();
	}
}
