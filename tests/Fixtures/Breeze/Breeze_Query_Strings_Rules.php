<?php

/**
 * The parts of Breeze 2.6.5+ that the ad-parameter code reads.
 */
class Breeze_Query_Strings_Rules {

	/** @var string[] */
	public $ignored_list = array( 'gclid', 'utm_source', 'adid' );

	public static function add_stripped_vars_to_redirect( string $location ): string {
		return $location;
	}
}
