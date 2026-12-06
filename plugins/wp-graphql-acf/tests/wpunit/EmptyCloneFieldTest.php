<?php

/**
 * A clone field with no fields selected must not break the schema.
 *
 * Regression test for #4538: ACF stores `clone` as an empty string when nothing is selected, and
 * with "Prefix Field Names" on that string reached `array_map()` and threw a TypeError while the
 * schema was built. It runs on ACF Free too, because it only goes through the schema build.
 */
class EmptyCloneFieldTest extends \Tests\WPGraphQL\Acf\WPUnit\WPGraphQLAcfTestCase {

	public function tearDown(): void {
		acf_remove_local_field_group( 'group_empty_clone' );

		parent::tearDown();
	}

	public function empty_clone_cases(): array {
		return [
			'prefix field names on'  => [ 1 ],
			'prefix field names off' => [ 0 ],
		];
	}

	/**
	 * @dataProvider empty_clone_cases
	 *
	 * @param int $prefix_name Whether the clone field prefixes the names of the fields it clones.
	 */
	public function testEmptyCloneFieldDoesNotBreakSchema( int $prefix_name ): void {
		acf_add_local_field_group(
			[
				'key'                => 'group_empty_clone',
				'title'              => 'Empty Clone',
				'location'           => [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ] ] ],
				'show_in_graphql'    => 1,
				'graphql_field_name' => 'emptyCloneGroup',
				'fields'             => [
					[
						'key'             => 'field_empty_clone_text',
						'name'            => 'plain_text',
						'label'           => 'Plain Text',
						'type'            => 'text',
						'show_in_graphql' => 1,
					],
					[
						'key'             => 'field_empty_clone_clone',
						'name'            => 'empty_clone',
						'label'           => 'Empty Clone',
						'type'            => 'clone',
						'clone'           => '',
						'display'         => 'seamless',
						'prefix_name'     => $prefix_name,
						'show_in_graphql' => 1,
					],
				],
			]
		);

		$actual = $this->graphql(
			[
				'query' => '{ __type( name: "EmptyCloneGroup_Fields" ) { fields { name } } }',
			]
		);

		$this->assertArrayNotHasKey( 'errors', $actual );
		$this->assertContains( 'plainText', wp_list_pluck( $actual['data']['__type']['fields'], 'name' ) );
	}
}
