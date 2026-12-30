<?php
/**
 * Tests for the Form block submission.
 *
 * @package ghostkit
 */

/**
 * Form submission tests.
 */
class GhostKitFormTest extends WP_UnitTestCase {
	/**
	 * Default fields of a test form.
	 */
	const FIELDS = '<!-- wp:ghostkit/form-field-email {"slug":"field_email","label":"Your \"work\" email","required":true} /--><!-- wp:ghostkit/form-field-text {"slug":"field text","label":"Topic"} /-->';

	/**
	 * Mails sent during a test.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * What wp_mail() returns.
	 *
	 * @var bool
	 */
	private $is_mail_sent = true;

	/**
	 * Catch the mails.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	/**
	 * Reset the request.
	 */
	public function tear_down() {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Save the mail instead of sending it.
	 *
	 * @param null|bool $result Short-circuit value.
	 * @param array     $mail   Mail arguments.
	 * @return bool
	 */
	public function catch_mail( $result, $mail ) {
		$this->mails[] = $mail;

		return $this->is_mail_sent;
	}

	/**
	 * Render a form the visitor has just sent.
	 *
	 * @param array  $data       Sent fields.
	 * @param string $fields     Inner blocks.
	 * @param array  $attributes Form block attributes.
	 * @return string
	 */
	private function submit( $data, $fields = self::FIELDS, $attributes = array() ) {
		$form          = WP_Block_Type_Registry::get_instance()->get_registered( 'ghostkit/form' )->render_callback[0];
		$content       = '<!-- wp:ghostkit/form ' . wp_json_encode( (object) $attributes ) . ' -->' . $fields . '<!-- /wp:ghostkit/form -->';
		$form->form_id = 0;

		preg_match( '/name="ghostkit_form_id" value="(\w+)"/', do_blocks( $content ), $form_id );

		$_POST = wp_slash(
			array_merge(
				array(
					'ghostkit_form_id'  => $form_id[1],
					'__' . $form_id[1] => wp_create_nonce( 'ghostkit_form' ),
				),
				$data
			)
		);

		$form->form_id = 0;
		$form->get_post_data();

		return do_blocks( $content );
	}

	/**
	 * The mail lists the sent values under the labels of the form.
	 */
	public function test_mail_has_the_sent_fields() {
		$html = $this->submit(
			array(
				'field_email' => array(
					'label' => 'Changed label',
					'value' => 'visitor@example.org',
				),
				'field_text'  => array(
					'label' => 'Topic',
					'value' => "It's 0",
				),
			)
		);

		$this->assertStringContainsString( 'ghostkit-alert-form-success', $html );
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'visitor@example.org', $this->mails[0]['message'] );
		$this->assertStringContainsString( '<strong>Your &quot;work&quot; email</strong>', $this->mails[0]['message'] );
		$this->assertStringContainsString( "It's 0", html_entity_decode( $this->mails[0]['message'] ) );
		$this->assertStringNotContainsString( 'Changed label', $this->mails[0]['message'] );
		$this->assertContains( 'Reply-To: visitor@example.org', $this->mails[0]['headers'] );
	}

	/**
	 * The mail shows the sent values as text, and keeps the markup of the author.
	 */
	public function test_mail_shows_values_as_text() {
		$options = '<!-- wp:ghostkit/form-field-checkbox {"slug":"items","label":"Items"} /-->';

		$this->submit(
			array(
				'field_email' => array( 'value' => 'visitor@example.org' ),
				'field_text'  => array( 'value' => "Tom & \"Ann\": < b >1 < 2< /b >\nSecond line" ),
				'items'       => array( 'value' => array( '< i >One< /i >' ) ),
			),
			self::FIELDS . $options,
			array( 'mailMessage' => '<h2>New</h2>{field_text}<hr>{all_fields}' )
		);

		$message = $this->mails[0]['message'];

		$this->assertStringContainsString( '<h2>New</h2>', $message );
		$this->assertStringContainsString( 'visitor@example.org', $message );
		$this->assertDoesNotMatchRegularExpression( '/<(b|i)>/', $message );
		$this->assertStringContainsString( 'Tom & "Ann": < b >1 < 2< /b >', html_entity_decode( $message ) );
		$this->assertStringContainsString( '<li>&lt; i &gt;One', $message );
		$this->assertMatchesRegularExpression( '#<br ?/?>\s*Second line</p>#', $message );
	}

	/**
	 * Codes work in the texts of the author, and a code inside a sent value is text.
	 */
	public function test_mail_reads_codes_of_the_author_only() {
		$this->submit(
			array(
				'field_email' => array( 'value' => 'visitor@example.org' ),
				'field_text'  => array( 'value' => 'My {all_fields} {field_email}' ),
			),
			'<!-- wp:ghostkit/form-field-text {"slug":"field_text"} /-->' . self::FIELDS,
			array(
				'mailSubject' => '{field_text}: {field_email}, {field_email}',
				'mailMessage' => '{field_text}',
			)
		);

		$this->assertSame( 'My {all_fields} {field_email}: visitor@example.org, visitor@example.org', $this->mails[0]['subject'] );
		$this->assertStringContainsString( 'My {all_fields} {field_email}', $this->mails[0]['message'] );
	}

	/**
	 * Sent fields the form does not have stay out of the mail, unless a filter adds them.
	 */
	public function test_mail_has_only_form_fields() {
		$data = array(
			'field_email' => array( 'value' => 'visitor@example.org' ),
			'extra'       => array(
				'label' => 'Extra field',
				'value' => 'Extra value',
			),
		);

		$this->submit( $data );
		$this->assertStringNotContainsString( 'Extra', $this->mails[0]['message'] );

		add_filter(
			'gkt_form_fields',
			static function ( $fields ) {
				return $fields + array( 'extra' => array() );
			}
		);
		$this->submit( $data );
		$this->assertStringContainsString( '<strong>Extra field</strong>', $this->mails[1]['message'] );
		$this->assertStringContainsString( 'Extra value', $this->mails[1]['message'] );
	}

	/**
	 * A field printed by a shortcode is a field of the form.
	 */
	public function test_mail_has_the_fields_of_a_shortcode() {
		add_shortcode(
			'test_details',
			static function () {
				return '<input type="hidden" name="details[label]" value="Details"><input name="details[value]" required>';
			}
		);
		$fields = '<!-- wp:shortcode -->[test_details]<!-- /wp:shortcode -->';

		$this->submit( array( 'details' => array( 'value' => 'Second floor' ) ), $fields );
		$this->submit( array( 'details' => array( 'value' => '' ) ), $fields );
		remove_shortcode( 'test_details' );

		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( '<strong>Details</strong>', $this->mails[0]['message'] );
		$this->assertStringContainsString( 'Second floor', $this->mails[0]['message'] );
	}

	/**
	 * The browser sends both values of two fields with one name, and PHP keeps the last one.
	 */
	public function test_last_of_two_fields_with_one_name_decides() {
		$required = '<!-- wp:ghostkit/form-field-text {"slug":"field","label":"One","required":true} /-->';
		$optional = '<!-- wp:ghostkit/form-field-textarea {"slug":"field","label":"Two"} /-->';
		$sent     = array( 'field' => array( 'value' => '' ) );

		$this->submit( $sent, $optional . $required );
		$this->assertCount( 0, $this->mails );

		$this->submit( $sent, $required . $optional );
		$this->assertCount( 1, $this->mails );
	}

	/**
	 * Fields a visitor may leave empty in the browser.
	 *
	 * @return array
	 */
	public function data_required_fields() {
		$options = '"options":[{"label":"One","value":"0","selected":false}]';

		return array(
			'empty text'             => array( 'text', '', array( 'value' => '' ), false ),
			'missing text'           => array( 'text', '', array( 'label' => 'Field' ), false ),
			'zero'                   => array( 'number', '', array( 'value' => '0' ), true ),
			'unchecked checkbox'     => array( 'checkbox', $options, array( 'label' => 'Field' ), false ),
			'checked checkbox'       => array( 'checkbox', $options, array( 'value' => array( '0' ) ), true ),
			'unchecked radio'        => array( 'radio', $options, array( 'label' => 'Field' ), false ),
			'empty select'           => array( 'select', $options, array( 'value' => '' ), false ),
			'empty textarea'         => array( 'textarea', '', array( 'value' => '' ), false ),
			'first name without last' => array(
				'name',
				'"nameFields":"first-last"',
				array(
					'value' => 'Ann',
					'last'  => '',
				),
				true,
			),
			'hidden field'           => array( 'hidden', '', array( 'value' => '' ), true ),
		);
	}

	/**
	 * A required field without a value stops the mail.
	 *
	 * @dataProvider data_required_fields
	 *
	 * @param string $type       Field type.
	 * @param string $attributes Block attributes as JSON.
	 * @param array  $sent       Sent field.
	 * @param bool   $is_sent    Whether the form sends the mail.
	 */
	public function test_required_field( $type, $attributes, $sent, $is_sent ) {
		$field = '<!-- wp:ghostkit/form-field-' . $type . ' {"slug":"field","label":"Field","required":true' . ( $attributes ? ',' . $attributes : '' ) . '} /-->';
		$html  = $this->submit( array( 'field' => $sent ), $field );

		$this->assertCount( $is_sent ? 1 : 0, $this->mails );
		$this->assertStringContainsString( $is_sent ? 'ghostkit-alert-form-success' : 'Please fill in all required fields.', $html );
	}

	/**
	 * An email field holds one address, and the author can send the mail to several.
	 */
	public function test_email_field_holds_one_address() {
		$this->submit(
			array(
				'field_email' => array( 'value' => 'one@example.org, two@example.org' ),
				'field_text'  => array( 'value' => 'One, two' ),
			),
			self::FIELDS,
			array(
				'mailTo'      => 'team@example.org, {field_email}',
				'mailSubject' => '{field_text}',
			)
		);

		$this->assertSame( 'team@example.org, one@example.org', $this->mails[0]['to'] );
		$this->assertContains( 'Reply-To: one@example.org', $this->mails[0]['headers'] );
		$this->assertSame( 'One, two', $this->mails[0]['subject'] );
	}

	/**
	 * Whatever is sent for an email field, the mail goes to one address of it.
	 *
	 * @dataProvider data_email_field_parts
	 *
	 * @param array  $sent Sent data of the field.
	 * @param string $to   Address the mail goes to.
	 */
	public function test_email_field_ignores_other_parts( $sent, $to ) {
		$this->submit( array( 'field_email' => $sent ), self::FIELDS, array( 'mailTo' => 'team@example.org, {field_email}' ) );

		$this->assertSame( 'team@example.org, ' . $to, $this->mails[0]['to'] );
	}

	/**
	 * Data the Email block does not send.
	 *
	 * @return array
	 */
	public function data_email_field_parts() {
		$one = 'one@example.org';

		return array(
			'last name'   => array(
				array(
					'value' => $one,
					'last'  => ', two@example.org',
				),
				$one,
			),
			'middle name' => array(
				array(
					'value'  => $one,
					'middle' => ', two@example.org',
				),
				$one,
			),
			'list'        => array( array( 'value' => array( 'x,two@example.org,y' ) ), '' ),
		);
	}

	/**
	 * An input the author lets hold several addresses keeps them.
	 */
	public function test_email_input_with_multiple_keeps_its_list() {
		$list = 'one@example.org,two@example.org';

		$this->submit( array( 'team' => array( 'value' => $list ) ), '<input type="email" name="team[value]" multiple>', array( 'mailTo' => '{team}' ) );

		$this->assertSame( $list, $this->mails[0]['to'] );
	}

	/**
	 * A field that is not required may be empty.
	 */
	public function test_optional_field_may_be_empty() {
		$this->submit(
			array(
				'field_email' => array( 'value' => 'visitor@example.org' ),
				'field_text'  => array( 'value' => '' ),
			)
		);

		$this->assertCount( 1, $this->mails );
	}

	/**
	 * The filter makes a field optional.
	 */
	public function test_filter_makes_a_field_optional() {
		add_filter(
			'gkt_form_fields',
			static function ( $fields ) {
				$fields['field_email']['required'] = false;
				return $fields;
			}
		);
		$this->submit( array( 'field_email' => array( 'value' => '' ) ) );

		$this->assertCount( 1, $this->mails );
	}

	/**
	 * A form with an old nonce or a filled honeypot sends no mail.
	 */
	public function test_nonce_and_honeypot() {
		$data = array( 'field_email' => array( 'value' => 'visitor@example.org' ) );

		$this->submit( $data + array( 'ghostkit_verify_email' => 'bot@example.org' ) );
		$this->assertCount( 0, $this->mails );

		$html = $this->submit( $data + array( '__gkt_form_' . hash( 'crc32b', 'ghostkit_form_0' ) => 'old' ) );
		$this->assertCount( 0, $this->mails );
		$this->assertStringContainsString( 'ghostkit-alert-form-error', $html );
	}

	/**
	 * With reCAPTCHA keys the mail goes out only for a good score.
	 */
	public function test_recaptcha_score() {
		update_option( 'ghostkit_google_recaptcha_api_site_key', 'site' );
		update_option( 'ghostkit_google_recaptcha_api_secret_key', 'secret' );

		$score = 0.1;
		add_filter(
			'pre_http_request',
			static function () use ( &$score ) {
				return array(
					'body'     => wp_json_encode(
						array(
							'success' => true,
							'action'  => 'ghostkit',
							'score'   => $score,
						)
					),
					'response' => array( 'code' => 200 ),
				);
			}
		);

		$data = array( 'field_email' => array( 'value' => 'visitor@example.org' ) );

		$this->submit( $data );
		$this->assertCount( 0, $this->mails, 'No token.' );

		$data['ghostkit_form_google_recaptcha'] = 'token';
		$this->submit( $data );
		$this->assertCount( 0, $this->mails, 'Low score.' );

		$score = 0.9;
		$this->submit( $data );
		$this->assertCount( 1, $this->mails, 'Good score.' );
	}

	/**
	 * A visitor goes to the address from the settings, with all its parameters.
	 */
	public function test_redirect_keeps_the_address() {
		$data = array( 'field_email' => array( 'value' => 'visitor@example.org' ) );
		$url  = 'https://example.org/thanks/?a=1&b=2#top';
		$html = $this->submit(
			$data,
			self::FIELDS,
			array(
				'confirmationType'     => 'redirect',
				'confirmationRedirect' => $url,
			)
		);

		preg_match( '/window\.location\.href = (.*);/', $html, $address );
		$this->assertSame( $url, json_decode( $address[1] ) );
	}

	/**
	 * A redirect without an address shows the confirmation message.
	 */
	public function test_redirect_without_address_shows_the_message() {
		$data = array( 'field_email' => array( 'value' => 'visitor@example.org' ) );
		$html = $this->submit(
			$data,
			self::FIELDS,
			array(
				'confirmationType'    => 'redirect',
				'confirmationMessage' => 'Thanks for the letter',
			)
		);

		$this->assertStringContainsString( 'Thanks for the letter', $html );
		$this->assertStringNotContainsString( 'window.location.href', $html );
	}

	/**
	 * When the mail is not sent, the visitor sees a message of the form.
	 */
	public function test_mail_failure_shows_the_form_message() {
		$this->is_mail_sent = false;

		// A notice of any other plugin earlier on the page.
		@trigger_error( 'Notice of another plugin' ); // phpcs:ignore
		$html = $this->submit( array( 'field_email' => array( 'value' => 'visitor@example.org' ) ) );

		$this->assertStringContainsString( 'Something went wrong while trying to send the form.', $html );
		$this->assertStringNotContainsString( 'another plugin', $html );
	}

	/**
	 * The form sends to the page it is on, also when the address has extra slashes.
	 *
	 * @dataProvider data_addresses
	 *
	 * @param string $request  Requested address.
	 * @param string $expected Address of the form.
	 */
	public function test_form_sends_to_its_page( $request, $expected ) {
		$previous               = $_SERVER['REQUEST_URI'];
		$_SERVER['REQUEST_URI'] = $request;
		$html                   = do_blocks( '<!-- wp:ghostkit/form -->' . self::FIELDS . '<!-- /wp:ghostkit/form -->' );
		$_SERVER['REQUEST_URI'] = $previous;

		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'form' );

		$this->assertSame( $expected, strstr( $processor->get_attribute( 'action' ), '#', true ) );
	}

	/**
	 * Requested addresses.
	 *
	 * @return array
	 */
	public function data_addresses() {
		return array(
			'page'              => array( '/contact/?a=1&b=2', '/contact/?a=1&b=2' ),
			'slashes inside'    => array( '/a//b/', '/a//b/' ),
			'two slashes'       => array( '//example.org/contact/', '/example.org/contact/' ),
			'removed character' => array( '/%0a/example.org/', '/example.org/' ),
			'brackets'          => array( '//[a]/', '/%5Ba%5D/' ),
		);
	}

	/**
	 * Brackets in the page address are text, and a shortcode the author adds to the form works.
	 */
	public function test_address_is_not_a_shortcode() {
		$runs = 0;
		add_shortcode(
			'form_test',
			static function () use ( &$runs ) {
				++$runs;
			}
		);

		$previous               = $_SERVER['REQUEST_URI'];
		$_SERVER['REQUEST_URI'] = '//[form_test]/';
		do_shortcode( do_blocks( '<!-- wp:ghostkit/form -->' . self::FIELDS . '<!-- /wp:ghostkit/form -->' ) );
		$from_address = $runs;
		do_shortcode( do_blocks( '<!-- wp:ghostkit/form -->' . self::FIELDS . '[form_test]<!-- /wp:ghostkit/form -->' ) );
		$_SERVER['REQUEST_URI'] = $previous;

		remove_shortcode( 'form_test' );

		$this->assertSame( 0, $from_address );
		$this->assertSame( 1, $runs );
	}

	/**
	 * A form takes the data sent with its own ID, also when a block inside prints another one.
	 */
	public function test_form_reads_its_own_id() {
		$other = '<input type="hidden" name="ghostkit_form_id" value="gkt_form_other" />';
		$html  = $this->submit( array( 'field_email' => array( 'value' => 'visitor@example.org' ) ) );
		$this->assertStringContainsString( 'ghostkit-alert-form-success', $html );

		$form          = WP_Block_Type_Registry::get_instance()->get_registered( 'ghostkit/form' )->render_callback[0];
		$form->form_id = 0;
		$_POST         = wp_slash(
			array(
				'ghostkit_form_id' => 'gkt_form_other',
				'__gkt_form_other' => wp_create_nonce( 'ghostkit_form' ),
				'field_email'      => array( 'value' => 'visitor@example.org' ),
			)
		);
		$form->get_post_data();
		$this->mails = array();

		$html = do_blocks( '<!-- wp:ghostkit/form -->' . $other . self::FIELDS . '<!-- /wp:ghostkit/form -->' );

		$this->assertStringContainsString( '<form', $html );
		$this->assertSame( array(), $this->mails );
	}

	/**
	 * Two forms with the same fields have different field ids, and each label points to its field.
	 */
	public function test_field_ids_are_unique() {
		$form = '<!-- wp:ghostkit/form -->' . self::FIELDS . '<!-- /wp:ghostkit/form -->';
		$html = do_blocks( $form . $form );

		preg_match_all( '/<label[^>]* for="([^"]+)"/', $html, $labels );
		preg_match_all( '/<input[^>]* id="(gkt_form_[^"]+)"/', $html, $ids );

		$this->assertCount( 4, array_unique( $ids[1] ) );
		$this->assertSame( $labels[1], $ids[1] );
	}

	/**
	 * Other blocks inside a form keep their ids, so links to them work.
	 */
	public function test_other_blocks_in_a_form_keep_ids() {
		$content = '<h2 id="terms" data-post-id="5">Terms</h2><p><a href="#terms">Terms</a></p>';
		$html    = do_blocks( '<!-- wp:ghostkit/form --><!-- wp:html -->' . $content . '<!-- /wp:html -->' . self::FIELDS . '<!-- /wp:ghostkit/form -->' );

		$this->assertStringContainsString( $content, $html );
	}
}
