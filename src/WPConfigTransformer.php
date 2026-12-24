<?php

/**
 * Transforms a wp-config.php file.
 */
class WPConfigTransformer {
	/**
	 * Append to end of file
	 */
	const ANCHOR_EOF = 'EOF';

	/**
	 * Path to the wp-config.php file.
	 *
	 * @var string
	 */
	protected $wp_config_path;

	/**
	 * Original source of the wp-config.php file.
	 *
	 * @var string
	 */
	protected $wp_config_src;

	/**
	 * Array of parsed configs.
	 *
	 * @var array<string, array<string, array{src: string, value: string, parts: array<string>, offset: int, value_offset: int}>>
	 */
	protected $wp_configs = array();

	/**
	 * Instantiates the class with a valid wp-config.php.
	 *
	 * @throws Exception If the wp-config.php file is missing.
	 * @throws Exception If the wp-config.php file is not writable.
	 *
	 * @param string $wp_config_path Path to a wp-config.php file.
	 * @param bool   $read_only      (optional) Whether to skip the constructor's writability check. Does not prevent `add()`, `update()`, or `remove()` from writing to a writable file.
	 */
	public function __construct( $wp_config_path, $read_only = false ) {
		$basename = basename( $wp_config_path );

		if ( ! file_exists( $wp_config_path ) ) {
			throw new Exception( "{$basename} does not exist." );
		}

		if ( ! $read_only && ! is_writable( $wp_config_path ) ) {
			throw new Exception( "{$basename} is not writable." );
		}

		$this->wp_config_path = $wp_config_path;
	}

	/**
	 * Checks if a config exists in the wp-config.php file.
	 *
	 * @throws Exception If the wp-config.php file is empty.
	 * @throws Exception If the requested config type is invalid.
	 *
	 * @param string $type Config type (constant or variable).
	 * @param string $name Config name.
	 *
	 * @return bool
	 */
	public function exists( $type, $name ) {
		$wp_config_src = (string) file_get_contents( $this->wp_config_path );

		if ( ! trim( $wp_config_src ) ) {
			throw new Exception( 'Config file is empty.' );
		}
		// Normalize the newline to prevent an issue coming from OSX.
		$this->wp_config_src = str_replace( array( "\r\n", "\n\r", "\r" ), "\n", $wp_config_src );
		$this->wp_configs    = $this->parse_wp_config( $this->wp_config_src );

		if ( ! isset( $this->wp_configs[ $type ] ) ) {
			throw new Exception( "Config type '{$type}' does not exist." );
		}

		return isset( $this->wp_configs[ $type ][ $name ] );
	}

	/**
	 * Get the value of a config in the wp-config.php file.
	 *
	 * @throws Exception If the wp-config.php file is empty.
	 * @throws Exception If the requested config type is invalid.
	 *
	 * @param string $type Config type (constant or variable).
	 * @param string $name Config name.
	 *
	 * @return string|null
	 */
	public function get_value( $type, $name ) {
		$wp_config_src = (string) file_get_contents( $this->wp_config_path );

		if ( ! trim( $wp_config_src ) ) {
			throw new Exception( 'Config file is empty.' );
		}

		$this->wp_config_src = $wp_config_src;
		$this->wp_configs    = $this->parse_wp_config( $this->wp_config_src );

		if ( ! isset( $this->wp_configs[ $type ] ) ) {
			throw new Exception( "Config type '{$type}' does not exist." );
		}

		return $this->wp_configs[ $type ][ $name ]['value'];
	}

	/**
	 * Adds a config to the wp-config.php file.
	 *
	 * @throws Exception If the config name is not a valid PHP identifier.
	 * @throws Exception If the config value provided is not a string.
	 * @throws Exception If the config placement anchor could not be located.
	 *
	 * @param string               $type    Config type (constant or variable).
	 * @param string               $name    Config name.
	 * @param string               $value   Config value.
	 * @param array<string, mixed> $options (optional) Array of special behavior options.
	 *
	 * @return bool
	 *
	 * @phpstan-param array{raw?: bool, anchor?: string, separator?: string, placement?: 'before'|'after'} $options
	 */
	public function add( $type, $name, $value, array $options = array() ) {
		if ( ! is_string( $name ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/D', $name ) ) {
			throw new Exception( 'Config name must be a valid PHP identifier.' );
		}

		if ( ! is_string( $value ) ) {
			throw new Exception( 'Config value must be a string.' );
		}

		if ( $this->exists( $type, $name ) ) {
			return false;
		}

		$defaults = array(
			'raw'       => false, // Display value in raw format without quotes.
			'anchor'    => "/* That's all, stop editing!", // Config placement anchor string.
			'separator' => PHP_EOL, // Separator between config definition and anchor string.
			'placement' => 'before', // Config placement direction (insert before or after).
		);

		list( $raw, $anchor, $separator, $placement ) = array_values( array_merge( $defaults, $options ) );

		$raw       = (bool) $raw;
		$anchor    = (string) $anchor;
		$separator = (string) $separator;
		$placement = (string) $placement;

		if ( self::ANCHOR_EOF === $anchor ) {
			$contents = $this->wp_config_src . $this->normalize( $type, $name, $this->format_value( $value, $raw ) );
		} else {
			$anchor_pos = strpos( $this->wp_config_src, $anchor );

			if ( false === $anchor_pos ) {
				throw new Exception( 'Unable to locate placement anchor.' );
			}

			$new_src = $this->normalize( $type, $name, $this->format_value( $value, $raw ) );

			if ( 'after' === $placement ) {
				// Append past the end of the anchor's line: an anchor can match just part of
				// a line, and the config would otherwise be inserted into the middle of it.
				// A newline of the anchor's own already ends that line.
				$anchor_end = $anchor_pos + strlen( rtrim( $anchor, "\n" ) );
				$line_end   = strpos( $this->wp_config_src, "\n", $anchor_end );
				$insert_pos = ( false === $line_end ) ? strlen( $this->wp_config_src ) : $line_end;
				$contents   = substr_replace( $this->wp_config_src, $separator . $new_src, $insert_pos, 0 );
			} else {
				// Only replace the first occurrence, in case the anchor appears more than once.
				$contents = substr_replace( $this->wp_config_src, $new_src . $separator . $anchor, $anchor_pos, strlen( $anchor ) );
			}
		}

		return $this->save( $contents );
	}

	/**
	 * Updates an existing config in the wp-config.php file.
	 *
	 * @throws Exception If the config is missing, is to be added, and its name is not a valid PHP identifier.
	 * @throws Exception If the config value provided is not a string.
	 *
	 * @param string               $type    Config type (constant or variable).
	 * @param string               $name    Config name.
	 * @param string               $value   Config value.
	 * @param array<string, mixed> $options (optional) Array of special behavior options.
	 *
	 * @return bool
	 *
	 * @phpstan-param array{add?: bool, raw?: bool, normalize?: bool, anchor?: string, separator?: string, placement?: 'before'|'after'} $options
	 */
	public function update( $type, $name, $value, array $options = array() ) {
		if ( ! is_string( $value ) ) {
			throw new Exception( 'Config value must be a string.' );
		}

		$defaults = array(
			'add'       => true, // Add the config if missing.
			'raw'       => false, // Display value in raw format without quotes.
			'normalize' => false, // Normalize config output using WP Coding Standards.
		);

		list( $add, $raw, $normalize ) = array_values( array_merge( $defaults, $options ) );

		$add       = (bool) $add;
		$raw       = (bool) $raw;
		$normalize = (bool) $normalize;

		if ( ! $this->exists( $type, $name ) ) {
			if ( ! $add ) {
				return false;
			}
			unset( $options['add'], $options['normalize'] );
			return $this->add( $type, $name, $value, $options );
		}

		$config = $this->wp_configs[ $type ][ $name ];

		/**
		 * @var string $new_value
		 */
		$new_value = $this->format_value( $value, $raw );

		if ( $normalize ) {
			$new_src  = $this->normalize( $type, $name, $new_value );
			$contents = substr_replace( $this->wp_config_src, $new_src, $config['offset'], strlen( $config['src'] ) );
		} else {
			$contents = substr_replace( $this->wp_config_src, $new_value, $config['value_offset'], strlen( $config['value'] ) );
		}

		return $this->save( $contents );
	}

	/**
	 * Removes a config from the wp-config.php file.
	 *
	 * @param string $type Config type (constant or variable).
	 * @param string $name Config name.
	 *
	 * @return bool
	 */
	public function remove( $type, $name ) {
		if ( ! $this->exists( $type, $name ) ) {
			return false;
		}

		return $this->save( $this->remove_config( $type, $name, $this->wp_config_src ) );
	}

	/**
	 * Removes the definitions of a constant or assignments of a variable from the source.
	 *
	 * Statements are found with the PHP tokenizer, so copies inside comments or strings
	 * are ignored, a semicolon or closing parenthesis in a string does not end a statement
	 * early, and a comment after a statement does not make the removal run into the
	 * statements that follow it.
	 *
	 * See: https://github.com/wp-cli/wp-config-transformer/issues/73
	 * See: https://github.com/wp-cli/wp-config-transformer/issues/75
	 *
	 * @param string $type Config type (constant or variable).
	 * @param string $name Config name (for variables, without the leading dollar sign).
	 * @param string $src  Config file source.
	 *
	 * @return string
	 */
	protected function remove_config( $type, $name, $src ) {
		$tokens = $this->tokenize( $src );

		/** @var array<int, array{0: int, 1: int}> $statements */
		$statements = array();

		// Exclude braceless control-structure bodies so removing one cannot leave a dangling header.
		foreach ( $this->find_config_statements( $tokens, false ) as $statement ) {
			if ( $type !== $statement['type'] || $name !== $statement['name'] ) {
				continue;
			}

			$first = $statement['start'];
			$end   = $statement['end'];
			$prev  = array_pop( $statements );
			if ( null !== $prev ) {
				if ( $first <= $prev[1] ) {
					// Already enclosed by an earlier matched statement (e.g. a closure inside its value).
					$statements[] = $prev;
					continue;
				}

				// Merge adjacent matches on the same line so a line holding only removed statements is dropped cleanly.
				$prev_offset = $tokens[ $prev[1] ][2] + strlen( $tokens[ $prev[1] ][1] );
				$between     = substr( $src, $prev_offset, $tokens[ $first ][2] - $prev_offset );
				if ( '' === trim( $between, " \t" ) ) {
					$first = $prev[0];
				} else {
					$statements[] = $prev;
				}
			}
			$statements[] = array( $first, $end );
		}

		$contents = '';
		$copied   = 0;
		foreach ( $statements as $statement ) {
			$range     = $this->get_statement_removal_range( $tokens, $statement[0], $statement[1], $src );
			$start     = max( $range[0], $copied );
			$contents .= substr( $src, $copied, $start - $copied );
			$copied    = max( $range[1], $copied );
		}

		return $contents . substr( $src, $copied );
	}

	/**
	 * Tokenizes PHP source into tuples of token ID, text, and byte offset.
	 *
	 * @param string $src Config file source.
	 *
	 * @return array<int, array{0: int|string, 1: string, 2: int}>
	 */
	protected function tokenize( $src ) {
		$tokens = array();
		$offset = 0;
		foreach ( token_get_all( $src ) as $token ) {
			if ( is_array( $token ) ) {
				$text     = $token[1];
				$tokens[] = array( $token[0], $text, $offset );
			} else {
				$text     = $token;
				$tokens[] = array( $token, $text, $offset );
			}
			$offset += strlen( $text );
		}

		return $tokens;
	}

	/**
	 * Finds constant definition and variable assignment statements in tokenized PHP source.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens            Tokens with their offsets.
	 * @param bool                                                $include_braceless Whether to include the single-statement body of a braceless control structure.
	 *
	 * @return array<int, array{type: 'constant'|'variable', name: string, start: int, end: int, value_start: int, value_end: int, mid_start: int, tail_start: int|null}>
	 */
	protected function find_config_statements( array $tokens, $include_braceless = false ) {
		$openers          = array(
			'('                        => true,
			'['                        => true,
			'{'                        => true,
			T_CURLY_OPEN               => true,
			T_DOLLAR_OPEN_CURLY_BRACES => true,
		);
		$group_openers    = array(
			'(' => true,
			'[' => true,
		);
		$brace_openers    = array(
			'{'                        => true,
			T_CURLY_OPEN               => true,
			T_DOLLAR_OPEN_CURLY_BRACES => true,
		);
		$control_keywords = array(
			T_IF      => true,
			T_ELSEIF  => true,
			T_WHILE   => true,
			T_FOR     => true,
			T_FOREACH => true,
			T_SWITCH  => true,
			T_DECLARE => true,
		);

		// From PHP 8.0, `#[` opens an attribute that a plain `]` closes. Before that, it starts a comment.
		if ( defined( 'T_ATTRIBUTE' ) ) {
			$attribute = constant( 'T_ATTRIBUTE' );
			if ( is_int( $attribute ) ) {
				$openers[ $attribute ]       = true;
				$group_openers[ $attribute ] = true;
			}
		}

		$count            = count( $tokens );
		$matches          = array();
		$statement_start  = true;    // Whether the next significant token starts a statement.
		$after_header     = false;   // Whether the previous significant token ends a control structure header, or is `else`.
		$previous         = null;    // ID of the previous significant token.
		$groups           = array(); // For each open parenthesis or bracket, whether it encloses a control structure header.
		$braces           = array(); // For each open curly brace, whether it encloses a function body.
		$scopes           = array(); // Stack of open 'group' and 'brace' delimiters.
		$function_pending = false;   // Whether a function declaration has started, but not its body.
		$label_pending    = false;   // Whether a `case` or `default` label has started, but not its colon.
		$ternaries        = 0;       // Number of `?` in the statement still waiting for their `:`.

		for ( $i = 0; $i < $count; ++$i ) {
			$id = $tokens[ $i ][0];
			if ( T_WHITESPACE === $id || T_COMMENT === $id || T_DOC_COMMENT === $id ) {
				continue;
			}

			$at_statement_start = $statement_start || ( $include_braceless && ( $after_header || T_DO === $previous ) );
			$closes_header      = false;

			if ( isset( $group_openers[ $id ] ) ) {
				$groups[] = '(' === $id && null !== $previous && isset( $control_keywords[ $previous ] );
				$scopes[] = 'group';
			} elseif ( ')' === $id || ']' === $id ) {
				$closes_header = true === array_pop( $groups );
				array_pop( $scopes );
			} elseif ( isset( $brace_openers[ $id ] ) ) {
				$braces[]         = $function_pending;
				$scopes[]         = 'brace';
				$function_pending = false;
			} elseif ( '}' === $id ) {
				array_pop( $braces );
				array_pop( $scopes );
			} elseif ( T_FUNCTION === $id ) {
				$function_pending = true;
			} elseif ( ';' === $id && 'group' !== end( $scopes ) ) {
				// An abstract or interface method has no body.
				$function_pending = false;
			}

			// The colon after a control structure header or `else` starts a block in alternative
			// syntax, and the one after a `case` or `default` label starts its statements.
			$block_colon = false;
			if ( '?' === $id ) {
				++$ternaries;
			} elseif ( ':' === $id && $ternaries > 0 ) {
				--$ternaries;
			} elseif ( ':' === $id ) {
				$block_colon = $after_header || $label_pending;
			} elseif ( T_CASE === $id || T_DEFAULT === $id ) {
				$label_pending = true;
			}

			// A semicolon in a `for` header does not end a statement, unlike one inside a nested brace block.
			$ends_statement  = ( ';' === $id && 'group' !== end( $scopes ) ) || $block_colon;
			$statement_start = $ends_statement || T_OPEN_TAG === $id || T_CLOSE_TAG === $id || '{' === $id || '}' === $id;
			$after_header    = $closes_header || T_ELSE === $id;
			$previous        = $id;

			if ( $statement_start ) {
				$label_pending = false;
				$ternaries     = 0;
			}

			if ( ! $at_statement_start ) {
				continue;
			}

			// Keep scanning into matched statements so global `define()` calls inside nested closures are still found.
			if ( T_VARIABLE === $id ) {
				// An assignment in a function body sets a local variable, not the config.
				if ( in_array( true, $braces, true ) ) {
					continue;
				}

				$match = $this->match_variable_statement( $tokens, $i, $openers );
			} elseif ( T_STRING === $id ) {
				$match = $this->match_constant_statement( $tokens, $i, $openers );
			} else {
				continue;
			}

			if ( null !== $match ) {
				$matches[] = $match;
			}
		}

		return $matches;
	}

	/**
	 * Matches a plain variable assignment statement starting at a given token.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens  Tokens with their offsets.
	 * @param int                                                 $start   Index of the variable token.
	 * @param array<int|string, true>                             $openers Map of token IDs that open a bracketed group.
	 *
	 * @return array{type: 'variable', name: string, start: int, end: int, value_start: int, value_end: int, mid_start: int, tail_start: null}|null
	 */
	protected function match_variable_statement( array $tokens, $start, array $openers ) {
		// The variable must be followed by a plain assignment.
		$equals = $this->next_significant_token( $tokens, $start + 1 );
		if ( null === $equals || '=' !== $tokens[ $equals ][0] ) {
			return null;
		}

		// Find the semicolon or close tag that ends the statement, outside any brackets in the value.
		$count       = count( $tokens );
		$value_start = null;
		$value_end   = null;
		$end         = null;
		$depth       = 0;
		for ( $j = $equals + 1; $j < $count; ++$j ) {
			$token_id = $tokens[ $j ][0];
			if ( T_WHITESPACE === $token_id || T_COMMENT === $token_id || T_DOC_COMMENT === $token_id ) {
				continue;
			}

			if ( isset( $openers[ $token_id ] ) ) {
				++$depth;
			} elseif ( ')' === $token_id || ']' === $token_id || '}' === $token_id ) {
				--$depth;
				if ( $depth < 0 ) {
					// The variable is inside an expression, such as an arm of a `match`.
					return null;
				}
			} elseif ( ';' === $token_id && 0 === $depth ) {
				$end = $j;
				break;
			} elseif ( T_CLOSE_TAG === $token_id ) {
				// The close tag ends the statement, but is not part of it.
				if ( 0 === $depth ) {
					$end = $value_end;
				}
				break;
			}

			if ( null === $value_start ) {
				$value_start = $j;
			}
			$value_end = $j;
		}

		if ( null === $end || null === $value_start || null === $value_end ) {
			return null;
		}

		return array(
			'type'        => 'variable',
			'name'        => substr( $tokens[ $start ][1], 1 ),
			'start'       => $start,
			'end'         => $end,
			'value_start' => $value_start,
			'value_end'   => $value_end,
			'mid_start'   => $equals,
			'tail_start'  => null,
		);
	}

	/**
	 * Matches a constant definition statement starting at a given token.
	 *
	 * Matches `define( 'NAME', ... )` with an optional leading `defined( '...' ) or` / `||` guard,
	 * terminated by a semicolon or PHP close tag.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens  Tokens with their offsets.
	 * @param int                                                 $start   Index of the first token of the statement.
	 * @param array<int|string, true>                             $openers Map of token IDs that open a bracketed group.
	 *
	 * @return array{type: 'constant', name: string, start: int, end: int, value_start: int, value_end: int, mid_start: int, tail_start: int}|null
	 */
	protected function match_constant_statement( array $tokens, $start, array $openers ) {
		$pos = $start;

		if ( T_STRING === $tokens[ $pos ][0] && 0 === strcasecmp( 'defined', $tokens[ $pos ][1] ) ) {
			$open  = $this->next_significant_token( $tokens, $pos + 1 );
			$guard = null !== $open && '(' === $tokens[ $open ][0] ? $this->next_significant_token( $tokens, $open + 1 ) : null;
			$close = null !== $guard && T_CONSTANT_ENCAPSED_STRING === $tokens[ $guard ][0] ? $this->next_significant_token( $tokens, $guard + 1 ) : null;
			$op    = null !== $close && ')' === $tokens[ $close ][0] ? $this->next_significant_token( $tokens, $close + 1 ) : null;
			$next  = null !== $op && ( T_LOGICAL_OR === $tokens[ $op ][0] || T_BOOLEAN_OR === $tokens[ $op ][0] ) ? $this->next_significant_token( $tokens, $op + 1 ) : null;

			if ( null === $next ) {
				return null;
			}

			$pos = $next;
		}

		if ( T_STRING !== $tokens[ $pos ][0] || 0 !== strcasecmp( 'define', $tokens[ $pos ][1] ) ) {
			return null;
		}

		$open = $this->next_significant_token( $tokens, $pos + 1 );
		if ( null === $open || '(' !== $tokens[ $open ][0] ) {
			return null;
		}

		$name_token = $this->next_significant_token( $tokens, $open + 1 );
		if ( null === $name_token || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $name_token ][0] ) {
			return null;
		}

		$literal = $tokens[ $name_token ][1];
		if ( "'" !== $literal[0] && '"' !== $literal[0] ) {
			return null;
		}

		$name = substr( $literal, 1, -1 );
		if ( 1 !== preg_match( '/^\w+$/D', $name ) ) {
			return null;
		}

		$comma = $this->next_significant_token( $tokens, $name_token + 1 );
		if ( null === $comma || ',' !== $tokens[ $comma ][0] ) {
			return null;
		}

		$count        = count( $tokens );
		$depth        = 1;
		$value_start  = null;
		$value_end    = null;
		$second_comma = null;
		$third_start  = null;
		$close        = null;
		for ( $j = $comma + 1; $j < $count; ++$j ) {
			$token_id = $tokens[ $j ][0];
			if ( T_WHITESPACE === $token_id || T_COMMENT === $token_id || T_DOC_COMMENT === $token_id ) {
				continue;
			}

			if ( isset( $openers[ $token_id ] ) ) {
				++$depth;
			} elseif ( ')' === $token_id || ']' === $token_id || '}' === $token_id ) {
				--$depth;
				if ( 0 === $depth ) {
					if ( ')' === $token_id ) {
						$close = $j;
					}
					break;
				}
			} elseif ( T_CLOSE_TAG === $token_id ) {
				break;
			} elseif ( ',' === $token_id && 1 === $depth && null === $second_comma ) {
				$second_comma = $j;
				continue;
			}

			if ( null === $second_comma ) {
				if ( null === $value_start ) {
					$value_start = $j;
				}
				$value_end = $j;
			} elseif ( null === $third_start ) {
				$third_start = $j;
			}
		}

		if ( null === $close || null === $value_start || null === $value_end ) {
			return null;
		}

		// Reject PHP 8 named arguments (e.g. `value:` or `case_insensitive:`) so positional slicing cannot misbind them.
		foreach ( array( $value_start, $third_start ) as $arg_start ) {
			if ( null !== $arg_start && T_STRING === $tokens[ $arg_start ][0] ) {
				$after_arg = $this->next_significant_token( $tokens, $arg_start + 1 );
				if ( null !== $after_arg && ':' === $tokens[ $after_arg ][0] ) {
					return null;
				}
			}
		}

		$after = $this->next_significant_token( $tokens, $close + 1 );
		if ( null === $after ) {
			return null;
		}

		if ( ';' === $tokens[ $after ][0] ) {
			$end = $after;
		} elseif ( T_CLOSE_TAG === $tokens[ $after ][0] ) {
			// The close tag ends the statement, but is not part of it.
			$end = $close;
		} else {
			return null;
		}

		return array(
			'type'        => 'constant',
			'name'        => $name,
			'start'       => $start,
			'end'         => $end,
			'value_start' => $value_start,
			'value_end'   => $value_end,
			'mid_start'   => $comma,
			'tail_start'  => ( null !== $second_comma && null !== $third_start ) ? $second_comma : $close,
		);
	}

	/**
	 * Finds the next token at or after the given index that is not whitespace or a comment.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens Tokens with their offsets.
	 * @param int                                                 $index  Index to start searching from.
	 *
	 * @return int|null Index of the next significant token, or null if none remains.
	 */
	protected function next_significant_token( array $tokens, $index ) {
		$count = count( $tokens );
		while ( $index < $count ) {
			$id = $tokens[ $index ][0];
			if ( T_WHITESPACE !== $id && T_COMMENT !== $id && T_DOC_COMMENT !== $id ) {
				return $index;
			}
			++$index;
		}

		return null;
	}

	/**
	 * Gets the byte range to remove for a statement, along with the comment and line break that follow it.
	 *
	 * @param array<int, array{0: int|string, 1: string, 2: int}> $tokens Tokens with their offsets.
	 * @param int                                                 $first  Index of the first token of the statement.
	 * @param int                                                 $last   Index of the last token of the statement.
	 * @param string                                              $src    Config file source.
	 *
	 * @return array{0: int, 1: int} Start and end offset.
	 */
	protected function get_statement_removal_range( array $tokens, $first, $last, $src ) {
		$start         = $tokens[ $first ][2];
		$statement_end = $tokens[ $last ][2] + strlen( $tokens[ $last ][1] );

		$line_start    = strrpos( substr( $src, 0, $start ), "\n" );
		$line_start    = false === $line_start ? 0 : $line_start + 1;
		$starts_line   = '' === trim( substr( $src, $line_start, $start - $line_start ), " \t" );
		$code_follows  = false;
		$line_end      = strlen( $src ); // Where the rest of the line ends, before the line break.
		$next_line     = strlen( $src ); // Where the next line starts.
		$count         = count( $tokens );
		$after_spacing = $statement_end;

		for ( $i = $last + 1; $i < $count; ++$i ) {
			list( $id, $text, $offset ) = $tokens[ $i ];

			if ( T_WHITESPACE === $id || T_COMMENT === $id || T_DOC_COMMENT === $id ) {
				$newline = strpos( $text, "\n" );
				if ( false === $newline ) {
					if ( T_WHITESPACE === $id && $i === $last + 1 ) {
						$after_spacing = $offset + strlen( $text );
					}
					continue;
				}

				// The line ends in whitespace, or in a `//` or `#` comment, which includes its line break before PHP 8.0.
				if ( T_WHITESPACE === $id || strlen( $text ) - 1 === $newline ) {
					$line_end  = $offset + $newline;
					$next_line = $line_end + 1;
					break;
				}
			}

			// Code, or a block comment that spans lines, follows on the same line.
			$code_follows = true;
			break;
		}

		if ( $code_follows ) {
			// Leave the rest of the line as it is.
			return array( $start, $after_spacing );
		}

		if ( $starts_line ) {
			// Remove the whole line.
			return array( $line_start, $next_line );
		}

		// Remove the statement, the trailing comment and the spacing before them, but keep the line break.
		return array( strlen( rtrim( substr( $src, 0, $start ), " \t" ) ), $line_end );
	}

	/**
	 * Applies formatting to a config value.
	 *
	 * @throws Exception When a raw value is requested for an empty string.
	 *
	 * @param string $value Config value.
	 * @param bool   $raw   Display value in raw format without quotes.
	 *
	 * @return bool|float|int|string|null
	 */
	protected function format_value( $value, $raw ) {
		if ( $raw && '' === trim( $value ) ) {
			throw new Exception( 'Raw value for empty string not supported.' );
		}

		return ( $raw ) ? $value : var_export( $value, true );
	}

	/**
	 * Normalizes the source output for a name/value pair.
	 *
	 * @throws Exception If the requested config type does not support normalization.
	 *
	 * @param string $type  Config type (constant or variable).
	 * @param string $name  Config name.
	 * @param bool|float|int|string|null $value Config value.
	 *
	 * @return string
	 */
	protected function normalize( $type, $name, $value ) {
		if ( 'constant' === $type ) {
			$placeholder = "define( '%s', %s );";
		} elseif ( 'variable' === $type ) {
			$placeholder = '$%s = %s;';
		} else {
			throw new Exception( "Unable to normalize config type '{$type}'." );
		}

		return sprintf( $placeholder, $name, $value );
	}

	/**
	 * Parses the source of a wp-config.php file.
	 *
	 * @param string $src Config file source.
	 *
	 * @return array<string, array<string, array{src: string, value: string, parts: array<string>, offset: int, value_offset: int}>>
	 */
	protected function parse_wp_config( $src ) {
		$configs             = array();
		$configs['constant'] = array();
		$configs['variable'] = array();

		$tokens = $this->tokenize( $src );

		// Include braceless control-structure bodies (e.g. legacy `if ( ! defined( 'ABSPATH' ) ) define( ... );`)
		// so they can still be read and updated in place. For duplicates, the last definition wins.
		foreach ( $this->find_config_statements( $tokens, true ) as $statement ) {
			$start_offset       = $tokens[ $statement['start'] ][2];
			$end_offset         = $tokens[ $statement['end'] ][2] + strlen( $tokens[ $statement['end'] ][1] );
			$value_start_offset = $tokens[ $statement['value_start'] ][2];
			$value_end_offset   = $tokens[ $statement['value_end'] ][2] + strlen( $tokens[ $statement['value_end'] ][1] );

			if ( null !== $statement['tail_start'] ) {
				$mid_offset  = $tokens[ $statement['mid_start'] ][2];
				$tail_offset = $tokens[ $statement['tail_start'] ][2];
				$parts       = array(
					substr( $src, $start_offset, $mid_offset - $start_offset ),
					substr( $src, $mid_offset, $tail_offset - $mid_offset ),
					substr( $src, $tail_offset, $end_offset - $tail_offset ),
				);
			} else {
				$mid_offset = $tokens[ $statement['mid_start'] ][2] + strlen( $tokens[ $statement['mid_start'] ][1] );
				$parts      = array(
					substr( $src, $start_offset, $mid_offset - $start_offset ),
					substr( $src, $mid_offset, $end_offset - $mid_offset ),
				);
			}

			$configs[ $statement['type'] ][ $statement['name'] ] = array(
				'src'          => substr( $src, $start_offset, $end_offset - $start_offset ),
				'value'        => substr( $src, $value_start_offset, $value_end_offset - $value_start_offset ),
				'parts'        => $parts,
				'offset'       => $start_offset,
				'value_offset' => $value_start_offset,
			);
		}

		return $configs;
	}

	/**
	 * Saves new contents to the wp-config.php file.
	 *
	 * @throws Exception If the config file content provided is empty.
	 * @throws Exception If there is a failure when saving the wp-config.php file.
	 *
	 * @param string $contents New config contents.
	 *
	 * @return bool
	 */
	protected function save( $contents ) {
		if ( ! trim( $contents ) ) {
			throw new Exception( 'Cannot save the config file with empty contents.' );
		}

		if ( $contents === $this->wp_config_src ) {
			return false;
		}

		$real_path = realpath( $this->wp_config_path ) ?: $this->wp_config_path;
		$dir       = dirname( $real_path );

		if ( ! is_writable( $dir ) || ! $this->save_atomically( $real_path, $contents ) ) {
			$this->write_file( $this->wp_config_path, $contents );
		}

		return true;
	}

	/**
	 * Writes the new contents to a temporary file next to the config file and renames
	 * it over the config file, so that a failed write never leaves a truncated file.
	 *
	 * The temporary file gets the owner, group and mode of the original file. If that is
	 * not possible, or the rename is refused (e.g. a single-file bind mount, or a file that
	 * is open on Windows), the temporary file is removed and false is returned so that
	 * the caller can fall back to writing the file in place.
	 *
	 * Known limitation: because the config file is replaced by a new inode, attributes
	 * that PHP cannot read or copy without shelling out are not carried over. This
	 * includes POSIX access ACLs (e.g. a named-user read grant for the web server user),
	 * other extended attributes such as SELinux labels, and additional hard links. The
	 * new file only gets the directory's default ACL, if any, and its group mode bits
	 * are taken from the old file's mode, which on a file with an ACL reflects the ACL
	 * mask rather than the owning group's entry. Sites that rely on per-file ACLs for
	 * wp-config.php should grant access through a default ACL on the directory instead.
	 *
	 * @throws Exception If the temporary file cannot be written completely.
	 *
	 * @param string $real_path Resolved path of the wp-config.php file.
	 * @param string $contents  New config contents.
	 *
	 * @return bool True if the file was replaced, false if the caller should write in place.
	 */
	protected function save_atomically( $real_path, $contents ) {
		$dir = dirname( $real_path );

		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- Failures are checked below.
		$temp_file = @tempnam( $dir, '.wp-config-' );

		// tempnam() silently falls back to the system temp dir, where a rename is no longer atomic.
		if ( false === $temp_file || realpath( dirname( $temp_file ) ) !== realpath( $dir ) ) {
			if ( false !== $temp_file ) {
				@unlink( $temp_file );
			}
			return false;
		}

		$result = @file_put_contents( $temp_file, $contents, LOCK_EX );

		if ( strlen( $contents ) !== $result ) {
			@unlink( $temp_file );
			throw new Exception( 'Failed to update the config file.' );
		}

		$stat = @stat( $real_path );
		if ( false !== $stat ) {
			@chmod( $temp_file, $stat['mode'] & 0777 );
			@chown( $temp_file, $stat['uid'] );
			@chgrp( $temp_file, $stat['gid'] );
		}
		clearstatcache( true, $temp_file );
		$temp_stat = @stat( $temp_file );

		$same = false !== $stat && false !== $temp_stat
			&& $temp_stat['uid'] === $stat['uid']
			&& $temp_stat['gid'] === $stat['gid']
			&& ( $temp_stat['mode'] & 0777 ) === ( $stat['mode'] & 0777 );

		if ( ! $same || ! @rename( $temp_file, $real_path ) ) {
			@unlink( $temp_file );
			return false;
		}
		// phpcs:enable

		return true;
	}

	/**
	 * Writes the new contents directly to the config file.
	 *
	 * @throws Exception If the file cannot be written completely.
	 *
	 * @param string $path     Path of the wp-config.php file.
	 * @param string $contents New config contents.
	 *
	 * @return void
	 */
	protected function write_file( $path, $contents ) {
		$result = file_put_contents( $path, $contents, LOCK_EX );

		if ( strlen( $contents ) !== $result ) {
			throw new Exception( 'Failed to update the config file.' );
		}
	}
}
