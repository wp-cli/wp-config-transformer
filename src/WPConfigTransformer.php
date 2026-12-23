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
	 * @var array<string, array<string, array{src: string, value: string, parts: array<string>}>>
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

		$old_src   = $this->wp_configs[ $type ][ $name ]['src'];
		$old_value = $this->wp_configs[ $type ][ $name ]['value'];

		/**
		 * @var string $new_value
		 */
		$new_value = $this->format_value( $value, $raw );

		if ( $normalize ) {
			$new_src = $this->normalize( $type, $name, $new_value );
		} else {
			$new_parts    = $this->wp_configs[ $type ][ $name ]['parts'];
			$new_parts[1] = str_replace( $old_value, $new_value, $new_parts[1] ); // Only edit the value part.
			$new_src      = implode( '', $new_parts );
		}

		// Use a callback so backslashes and `$` in the new source are not read as references.
		$replacement = trim( $new_src );
		$contents    = (string) preg_replace_callback(
			sprintf( '/(?<=^|;|<\?php\s|<\?\s)(\s*?)%s/m', preg_quote( trim( $old_src ), '/' ) ),
			static function ( $matches ) use ( $replacement ) {
				return $matches[1] . $replacement;
			},
			$this->wp_config_src
		);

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

		if ( 'variable' === $type ) {
			return $this->save( $this->remove_variable( $name, $this->wp_config_src ) );
		}

		$pattern = sprintf(
			"/(?:(?<=^|;|\\{|\\}|\\*\\/|<\\?php\\s|<\\?\\s)|\\G)\\h*\\K(?:defined\s*\(\s*['\"][^'\\\"]+['\"]\s*\)\s*(?:or|\|\|)\s*)?\bdefine\s*\(\s*['\"]%s['\"]\s*,\s*(('[^']*'|\"[^\"]*\")|\s*(?:[\s\S]*?))\s*\)\s*;\s*/mi",
			preg_quote( $name, '/' )
		);

		$contents = (string) preg_replace( $pattern, '', $this->wp_config_src );

		return $this->save( $contents );
	}

	/**
	 * Removes the assignments of a variable from the source.
	 *
	 * The assignments are found with the PHP tokenizer, so that a semicolon in a string
	 * does not end a statement early, and a comment after a statement does not make
	 * the removal run into the statements that follow it.
	 *
	 * See: https://github.com/wp-cli/wp-config-transformer/issues/75
	 *
	 * @param string $name Variable name, without the leading dollar sign.
	 * @param string $src  Config file source.
	 *
	 * @return string
	 */
	protected function remove_variable( $name, $src ) {
		// Each token as its ID (a single character for simple tokens), text and byte offset.
		$tokens = array();
		$offset = 0;
		foreach ( token_get_all( $src ) as $token ) {
			$text     = is_array( $token ) ? $token[1] : $token;
			$tokens[] = array( is_array( $token ) ? $token[0] : $token, $text, $offset );
			$offset  += strlen( $text );
		}

		$insignificant    = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$openers          = array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES );
		$group_openers    = array( '(', '[' );
		$brace_openers    = array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES );
		$control_keywords = array( T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE );
		$count            = count( $tokens );
		$ranges           = array();

		// From PHP 8.0, `#[` opens an attribute that a plain `]` closes. Before that, it starts a comment.
		if ( defined( 'T_ATTRIBUTE' ) ) {
			$openers[]       = constant( 'T_ATTRIBUTE' );
			$group_openers[] = constant( 'T_ATTRIBUTE' );
		}

		$statement_start  = true;    // Whether the next significant token starts a statement.
		$after_header     = false;   // Whether the previous significant token ends a control structure header, or is `else`.
		$previous         = null;    // ID of the previous significant token.
		$groups           = array(); // For each open parenthesis or bracket, whether it encloses a control structure header.
		$braces           = array(); // For each open curly brace, whether it encloses a function body.
		$function_pending = false;   // Whether a function declaration has started, but not its body.
		$label_pending    = false;   // Whether a `case` or `default` label has started, but not its colon.
		$ternaries        = 0;       // Number of `?` in the statement still waiting for their `:`.

		for ( $i = 0; $i < $count; ++$i ) {
			$id = $tokens[ $i ][0];
			if ( in_array( $id, $insignificant, true ) ) {
				continue;
			}

			$at_statement_start = $statement_start;
			$closes_header      = false;

			if ( in_array( $id, $group_openers, true ) ) {
				$groups[] = '(' === $id && in_array( $previous, $control_keywords, true );
			} elseif ( ')' === $id || ']' === $id ) {
				$closes_header = true === array_pop( $groups );
			} elseif ( in_array( $id, $brace_openers, true ) ) {
				$braces[]         = $function_pending;
				$function_pending = false;
			} elseif ( '}' === $id ) {
				array_pop( $braces );
			} elseif ( T_FUNCTION === $id ) {
				$function_pending = true;
			} elseif ( ';' === $id && empty( $groups ) ) {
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

			// A semicolon in a `for` header does not end a statement.
			$ends_statement  = ( ';' === $id && empty( $groups ) ) || $block_colon;
			$statement_start = $ends_statement || in_array( $id, array( T_OPEN_TAG, T_CLOSE_TAG, '{', '}' ), true );
			$after_header    = $closes_header || T_ELSE === $id;
			$previous        = $id;

			if ( $statement_start ) {
				$label_pending = false;
				$ternaries     = 0;
			}

			// An assignment in a function body sets a local variable, not the config.
			if ( ! $at_statement_start || T_VARIABLE !== $id || '$' . $name !== $tokens[ $i ][1] || in_array( true, $braces, true ) ) {
				continue;
			}

			// The variable must be followed by a plain assignment.
			$next = $i + 1;
			while ( $next < $count && in_array( $tokens[ $next ][0], $insignificant, true ) ) {
				++$next;
			}
			if ( $next >= $count || '=' !== $tokens[ $next ][0] ) {
				continue;
			}

			// Find the semicolon or close tag that ends the statement, outside any brackets in the value.
			$end   = null;
			$last  = $next; // The last significant token so far.
			$depth = 0;
			for ( $j = $next + 1; $j < $count; ++$j ) {
				$id = $tokens[ $j ][0];
				if ( in_array( $id, $openers, true ) ) {
					++$depth;
				} elseif ( in_array( $id, array( ')', ']', '}' ), true ) ) {
					--$depth;
					if ( $depth < 0 ) {
						// The variable is inside an expression, such as an arm of a `match`.
						break;
					}
				} elseif ( ';' === $id && 0 === $depth ) {
					$end = $j;
					break;
				} elseif ( T_CLOSE_TAG === $id ) {
					if ( 0 === $depth ) {
						// The close tag ends the statement, but is not part of it.
						$end = $last;
					}
					break;
				}

				if ( ! in_array( $id, $insignificant, true ) ) {
					$last = $j;
				}
			}
			if ( null === $end ) {
				continue;
			}

			$ranges[]        = $this->get_statement_removal_range( $tokens, $i, $end, $src );
			$i               = $end;
			$statement_start = true;
			$after_header    = false;
			$previous        = ';';
		}

		$contents = '';
		$copied   = 0;
		foreach ( $ranges as $range ) {
			$start     = max( $range[0], $copied );
			$contents .= substr( $src, $copied, $start - $copied );
			$copied    = max( $range[1], $copied );
		}

		return $contents . substr( $src, $copied );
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
	 * @return array<string, array<string, array{src: string, value: string, parts: array<string>}>>
	 */
	protected function parse_wp_config( $src ) {
		$configs             = array();
		$configs['constant'] = array();
		$configs['variable'] = array();

		// Strip comments.
		foreach ( token_get_all( $src ) as $token ) {
			if ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( '//' === $token[1] ) {
					// For empty line comments, actually remove empty line comments instead of all double-slashes.
					// See: https://github.com/wp-cli/wp-config-transformer/issues/47
					$src = (string) preg_replace( '/' . preg_quote( '//', '/' ) . '$/m', '', $src );
				} else {
					$src = str_replace( $token[1], '', $src );
				}
			}
		}

		preg_match_all( '/(?<=^|;|<\?php\s|<\?\s)(\h*(?:defined\s*\(\s*[\'"][\w]+[\'"]\s*\)\s*(?:or|\|\|)\s*)?define\s*\(\s*[\'"](\w*?)[\'"]\s*)(,\s*(\'\'|""|\'[^\'\\\\]*(?:\\\\[\s\S][^\'\\\\]*)*\'|"[^"\\\\]*(?:\\\\[\s\S][^"\\\\]*)*"|[\s\S]*?)\s*,?\s*)((?:,\s*(?:true|false)[,\s]*)?\)\s*;)/im', $src, $constants );
		preg_match_all( '/(?<=^|;|<\?php\s|<\?\s)(\h*\$(\w+)\s*=)(\s*(\'\'|""|\'[^\'\\\\]*(?:\\\\[\s\S][^\'\\\\]*)*\'|"[^"\\\\]*(?:\\\\[\s\S][^"\\\\]*)*"|[\s\S]*?)\s*;)/im', $src, $variables );

		if ( ! empty( $constants[0] ) && ! empty( $constants[1] ) && ! empty( $constants[2] ) && ! empty( $constants[3] ) && ! empty( $constants[4] ) && ! empty( $constants[5] ) ) {
			foreach ( $constants[2] as $index => $name ) {
				$configs['constant'][ $name ] = array(
					'src'   => $constants[0][ $index ],
					'value' => $constants[4][ $index ],
					'parts' => array(
						$constants[1][ $index ],
						$constants[3][ $index ],
						$constants[5][ $index ],
					),
				);
			}
		}

		if ( ! empty( $variables[0] ) && ! empty( $variables[1] ) && ! empty( $variables[2] ) && ! empty( $variables[3] ) && ! empty( $variables[4] ) ) {
			// Remove duplicate(s), last definition wins.
			$variables[2] = array_reverse( array_unique( array_reverse( $variables[2], true ) ), true );
			foreach ( $variables[2] as $index => $name ) {
				$configs['variable'][ $name ] = array(
					'src'   => $variables[0][ $index ],
					'value' => $variables[4][ $index ],
					'parts' => array(
						$variables[1][ $index ],
						$variables[3][ $index ],
					),
				);
			}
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

		$result = file_put_contents( $this->wp_config_path, $contents, LOCK_EX );

		if ( false === $result ) {
			throw new Exception( 'Failed to update the config file.' );
		}

		return true;
	}
}
