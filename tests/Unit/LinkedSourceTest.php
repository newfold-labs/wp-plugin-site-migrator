<?php
/**
 * The destination's half of the standing link: asking a source that may not answer.
 *
 * Pairing proves only that the source can reach the destination. The ask is the first request in
 * the other direction, and when a firewall or a page cache stood in its way the destination's
 * screen said "Waiting" indefinitely. What is pinned here is that the ordinary wait and the
 * broken one are told apart, and that no cache can replay an answer from before the offer.
 *
 * @package NewfoldLabs\WP\SiteMigrator
 */

namespace NewfoldLabs\WP\SiteMigrator\Tests\Unit;

use NewfoldLabs\WP\SiteMigrator\Core\Transfer\LinkedSource;
use PHPUnit\Framework\TestCase;

class LinkedSourceTest extends TestCase {

	/**
	 * Temporary uploads directory for the current test.
	 *
	 * @var string
	 */
	protected $dir = '';

	protected function setUp(): void {
		parent::setUp();

		$this->dir = \Fixture::reset();

		\Fixture::$http     = array();
		\Fixture::$requests = array();

		LinkedSource::remember( 'https://source.test', \str_repeat( 'ab', 24 ) );
	}

	protected function tearDown(): void {
		\Fixture::rmdir( $this->dir );

		parent::tearDown();
	}

	/**
	 * A canned HTTP answer.
	 *
	 * @param int    $code Status.
	 * @param mixed  $body Decoded body, or a raw string.
	 * @param string $type Content type.
	 *
	 * @return array
	 */
	protected function answer( $code, $body, $type = 'application/json; charset=UTF-8' ) {
		return array(
			'response' => array( 'code' => $code ),
			'headers'  => array( 'content-type' => $type ),
			'body'     => \is_string( $body ) ? $body : \wp_json_encode( $body ),
		);
	}

	/**
	 * Nothing on offer yet is the ordinary wait, not a fault.
	 */
	public function test_a_json_404_is_reachable_and_not_offered() {
		\Fixture::$http = array( $this->answer( 404, array( 'code' => 'rest_no_route' ) ) );

		$answer = LinkedSource::ask();

		$this->assertFalse( $answer['offered'] );
		$this->assertTrue( $answer['reachable'] );
		$this->assertArrayNotHasKey( 'json', $answer, 'Internal bookkeeping must not reach the screen.' );
	}

	/**
	 * An offer is reachable and offered.
	 */
	public function test_an_offer_is_reachable() {
		\Fixture::$http = array(
			$this->answer(
				200,
				array(
					'offered' => true,
					'bytes'   => 10,
				)
			),
		);

		$answer = LinkedSource::ask();

		$this->assertTrue( $answer['offered'] );
		$this->assertTrue( $answer['reachable'] );
	}

	/**
	 * No connection at all is unreachable, with the transport's reason.
	 */
	public function test_no_connection_is_unreachable() {
		$answer = LinkedSource::ask();

		$this->assertFalse( $answer['reachable'] );
		$this->assertStringContainsString( 'Could not reach the source', $answer['error'] );
	}

	/**
	 * A firewall's HTML page on both URL shapes is unreachable, and says what to look at.
	 */
	public function test_a_firewall_page_is_unreachable_and_named() {
		\Fixture::$http = array(
			$this->answer( 403, '<html>Attention Required</html>', 'text/html' ),
			$this->answer( 403, '<html>Attention Required</html>', 'text/html' ),
		);

		$answer = LinkedSource::ask();

		$this->assertFalse( $answer['reachable'] );
		$this->assertSame( 403, $answer['status'] );
		$this->assertStringContainsString( 'firewall', $answer['error'] );
	}

	/**
	 * A REST API locked to signed-in users is unreachable, and says so.
	 */
	public function test_a_locked_rest_api_is_unreachable_and_named() {
		\Fixture::$http = array( $this->answer( 401, array( 'code' => 'rest_not_logged_in' ) ) );

		$answer = LinkedSource::ask();

		$this->assertFalse( $answer['reachable'] );
		$this->assertStringContainsString( 'security plugin', $answer['error'] );
	}

	/**
	 * Every ask is a URL no cache has seen, so a 404 from before Offer cannot be replayed.
	 */
	public function test_every_ask_is_a_fresh_url() {
		\Fixture::$http = array(
			$this->answer( 404, array( 'code' => 'rest_no_route' ) ),
			$this->answer( 404, array( 'code' => 'rest_no_route' ) ),
		);

		LinkedSource::ask();
		LinkedSource::ask();

		$first  = \Fixture::$requests[0]['url'];
		$second = \Fixture::$requests[1]['url'];

		$this->assertStringContainsString( 'nfd_sm_fresh=', $first );
		$this->assertNotSame( $first, $second );
		$this->assertSame( 'no-cache', \Fixture::$requests[0]['args']['headers']['Cache-Control'] );
	}
}
