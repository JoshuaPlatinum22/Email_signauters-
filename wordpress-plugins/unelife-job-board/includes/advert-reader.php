<?php
/**
 * Reads an uploaded job advert (PDF or Word .docx) and fills in the job from it.
 *
 * Built for the UNE Life job advert template: it looks for the template's headings
 * (Job details table, About the role, Key responsibilities, ...). Any other advert's text
 * becomes the job description. Image adverts and old .doc files cannot be read.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ */
/* Getting the text out of the file                                    */
/* ------------------------------------------------------------------ */

/**
 * Plain text of a PDF or .docx file, one line per line of the document ('' when it cannot be read).
 */
function ulj_advert_text( $path ) {
	if ( ! $path || ! is_readable( $path ) || filesize( $path ) > 15 * 1048576 ) {
		return '';
	}
	$head = (string) file_get_contents( $path, false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	try {
		if ( false !== strpos( $head, '%PDF' ) ) {
			return ULJ_Pdf_Reader::text_from_file( $path );
		}
		if ( 0 === strpos( $head, "PK\x03\x04" ) ) {
			return ulj_docx_text( $path );
		}
	} catch ( Throwable $e ) {
		return '';
	}
	return '';
}

/* ---------- Word (.docx) ---------- */

function ulj_docx_text( $path ) {
	if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
		return '';
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return '';
	}
	$xml = $zip->getFromName( 'word/document.xml' );
	$zip->close();
	if ( ! $xml ) {
		return '';
	}
	$dom = new DOMDocument();
	if ( ! @$dom->loadXML( $xml, LIBXML_NONET ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return '';
	}
	$xp = new DOMXPath( $dom );
	$xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
	$body = $xp->query( '//w:body' )->item( 0 );
	if ( ! $body ) {
		return '';
	}
	$lines = array();
	ulj_docx_walk( $body, $xp, $lines );
	return implode( "\n", $lines );
}

function ulj_docx_walk( $node, $xp, &$lines ) {
	foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		if ( ! ( $child instanceof DOMElement ) ) {
			continue;
		}
		if ( 'p' === $child->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			$lines[] = ulj_docx_para( $child, $xp );
		} elseif ( 'tbl' === $child->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			foreach ( $xp->query( 'w:tr', $child ) as $row ) {
				$cells = array();
				foreach ( $xp->query( 'w:tc', $row ) as $cell ) {
					$parts = array();
					foreach ( $xp->query( './/w:p', $cell ) as $p ) {
						$t = trim( ulj_docx_para( $p, $xp ) );
						if ( '' !== $t ) {
							$parts[] = $t;
						}
					}
					$cells[] = implode( ' ', $parts );
				}
				$lines[] = implode( "\t", $cells );
			}
		} elseif ( in_array( $child->localName, array( 'sdt', 'sdtContent', 'customXml' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			ulj_docx_walk( $child, $xp, $lines );
		}
	}
}

function ulj_docx_para( $p, $xp ) {
	$text = '';
	foreach ( $xp->query( './/w:r/w:t | .//w:r/w:tab | .//w:r/w:br | .//w:r/w:cr', $p ) as $n ) {
		$text .= 't' === $n->localName ? $n->textContent : ( 'tab' === $n->localName ? "\t" : "\n" ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}
	$style = $xp->query( 'w:pPr/w:pStyle/@w:val', $p )->item( 0 );
	if ( $xp->query( 'w:pPr/w:numPr', $p )->length || ( $style && false !== stripos( $style->nodeValue, 'List' ) ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$text = "\u{2022} " . $text;
	}
	return $text;
}

/* ---------- PDF ---------- */

class ULJ_Pdf_Ref {
	public $n;
	public function __construct( $n ) {
		$this->n = $n;
	}
}
class ULJ_Pdf_Str {
	public $s;
	public function __construct( $s ) {
		$this->s = $s;
	}
}
class ULJ_Pdf_Op {
	public $op;
	public function __construct( $op ) {
		$this->op = $op;
	}
}

/**
 * A small PDF text reader: enough for adverts saved from Word, Google Docs, Canva and similar.
 * It reads text drawn with standard fonts; scanned (picture-only) PDFs have no text to read.
 */
class ULJ_Pdf_Reader {
	const WS    = " \t\r\n\f\0";
	const DELIM = '()<>[]{}/%';

	private $data;
	private $objs  = array();
	private $fonts = array();

	public static function text_from_file( $path ) {
		$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === strpos( $data, '%PDF' ) || false !== strpos( $data, '/Encrypt' ) ) {
			return '';
		}
		$reader = new self( $data );
		return $reader->text();
	}

	private function __construct( $data ) {
		$this->data = $data;
		$this->load();
	}

	/* ----- tokens ----- */

	private static function skip( $s, &$i ) {
		$n = strlen( $s );
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( false !== strpos( self::WS, $c ) ) {
				$i++;
			} elseif ( '%' === $c ) {
				while ( $i < $n && "\n" !== $s[ $i ] && "\r" !== $s[ $i ] ) {
					$i++;
				}
			} else {
				break;
			}
		}
	}

	/**
	 * Parse one value at $i. Names come back as '/Name' strings, dictionaries as keyed arrays,
	 * arrays as lists, strings as ULJ_Pdf_Str, references as ULJ_Pdf_Ref and operators as ULJ_Pdf_Op.
	 */
	private static function parse( $s, &$i, $refs = true ) {
		self::skip( $s, $i );
		$n = strlen( $s );
		if ( $i >= $n ) {
			return null;
		}
		$c = $s[ $i ];
		if ( '<' === $c && '<' === ( $s[ $i + 1 ] ?? '' ) ) {
			$i  += 2;
			$dict = array();
			while ( true ) {
				self::skip( $s, $i );
				if ( $i >= $n ) {
					break;
				}
				if ( '>' === $s[ $i ] && '>' === ( $s[ $i + 1 ] ?? '' ) ) {
					$i += 2;
					break;
				}
				$key = self::parse( $s, $i, $refs );
				if ( ! is_string( $key ) ) {
					continue;
				}
				$dict[ substr( $key, 1 ) ] = self::parse( $s, $i, $refs );
			}
			return $dict;
		}
		if ( '<' === $c ) {
			$j = strpos( $s, '>', $i );
			if ( false === $j ) {
				$j = $n;
			}
			$hex = preg_replace( '/[^0-9A-Fa-f]/', '', substr( $s, $i + 1, $j - $i - 1 ) );
			if ( strlen( $hex ) % 2 ) {
				$hex .= '0';
			}
			$i = $j + 1;
			return new ULJ_Pdf_Str( (string) hex2bin( $hex ) );
		}
		if ( '[' === $c ) {
			$i++;
			$list = array();
			while ( true ) {
				self::skip( $s, $i );
				if ( $i >= $n ) {
					break;
				}
				if ( ']' === $s[ $i ] ) {
					$i++;
					break;
				}
				$list[] = self::parse( $s, $i, $refs );
			}
			return $list;
		}
		if ( '(' === $c ) {
			return new ULJ_Pdf_Str( self::literal( $s, $i ) );
		}
		if ( '/' === $c ) {
			$j = $i + 1;
			while ( $j < $n && false === strpos( self::WS . self::DELIM, $s[ $j ] ) ) {
				$j++;
			}
			$name = substr( $s, $i + 1, $j - $i - 1 );
			$i    = $j;
			return '/' . preg_replace_callback( '/#([0-9A-Fa-f]{2})/', function ( $m ) {
				return chr( hexdec( $m[1] ) );
			}, $name );
		}
		if ( false !== strpos( self::DELIM, $c ) ) {
			$i++;
			return new ULJ_Pdf_Op( $c );
		}
		$j = $i;
		while ( $j < $n && false === strpos( self::WS . self::DELIM, $s[ $j ] ) ) {
			$j++;
		}
		$tok = substr( $s, $i, $j - $i );
		$i   = $j;
		if ( is_numeric( $tok ) ) {
			$num = ( false !== strpos( $tok, '.' ) ) ? (float) $tok : (int) $tok;
			if ( $refs && is_int( $num ) && preg_match( '/\G\s+\d+\s+R(?=[\s\/<>\[\]()%]|$)/', $s, $m, 0, $i ) ) {
				$i += strlen( $m[0] );
				return new ULJ_Pdf_Ref( $num );
			}
			return $num;
		}
		if ( 'true' === $tok || 'false' === $tok ) {
			return 'true' === $tok;
		}
		if ( 'null' === $tok ) {
			return null;
		}
		return new ULJ_Pdf_Op( $tok );
	}

	private static function literal( $s, &$i ) {
		$n     = strlen( $s );
		$depth = 1;
		$out   = '';
		$i++;
		while ( $i < $n ) {
			$c = $s[ $i++ ];
			if ( '\\' === $c ) {
				if ( $i >= $n ) {
					break;
				}
				$e   = $s[ $i++ ];
				$map = array( 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f" );
				if ( isset( $map[ $e ] ) ) {
					$out .= $map[ $e ];
				} elseif ( "\r" === $e ) {
					if ( "\n" === ( $s[ $i ] ?? '' ) ) {
						$i++;
					}
				} elseif ( "\n" === $e ) {
					continue;
				} elseif ( $e >= '0' && $e <= '7' ) {
					$oct = $e;
					while ( strlen( $oct ) < 3 && $i < $n && $s[ $i ] >= '0' && $s[ $i ] <= '7' ) {
						$oct .= $s[ $i++ ];
					}
					$out .= chr( octdec( $oct ) & 255 );
				} else {
					$out .= $e;
				}
			} elseif ( '(' === $c ) {
				$depth++;
				$out .= $c;
			} elseif ( ')' === $c ) {
				if ( 0 === --$depth ) {
					break;
				}
				$out .= $c;
			} else {
				$out .= $c;
			}
		}
		return $out;
	}

	/* ----- objects ----- */

	private function load() {
		$d = $this->data;
		preg_match_all( '/(?<![0-9])(\d+)\s+(\d+)\s+obj\b/', $d, $m, PREG_OFFSET_CAPTURE );
		$skip_until = 0;
		foreach ( $m[0] as $k => $hit ) {
			$off = $hit[1];
			if ( $off < $skip_until ) {
				continue; // Inside a stream.
			}
			$num    = (int) $m[1][ $k ][0];
			$i      = $off + strlen( $hit[0] );
			$value  = self::parse( $d, $i );
			$stream = null;
			$j      = $i;
			self::skip( $d, $j );
			if ( 'stream' === substr( $d, $j, 6 ) ) {
				$j += 6;
				if ( "\r" === ( $d[ $j ] ?? '' ) ) {
					$j++;
				}
				if ( "\n" === ( $d[ $j ] ?? '' ) ) {
					$j++;
				}
				$len = is_array( $value ) && isset( $value['Length'] ) && is_int( $value['Length'] ) ? $value['Length'] : -1;
				if ( $len >= 0 && false !== strpos( (string) substr( $d, $j + $len, 20 ), 'endstream' ) ) {
					$end = $j + $len;
				} else {
					$end = strpos( $d, 'endstream', $j );
					$end = false === $end ? strlen( $d ) : $end;
					$len = -1;
				}
				$stream     = array( $j, $end, $len >= 0 );
				$skip_until = $end;
			}
			$this->objs[ $num ] = array( 'v' => $value, 's' => $stream );
		}

		// Lengths given as references.
		foreach ( $this->objs as $num => $o ) {
			if ( $o['s'] && ! $o['s'][2] && is_array( $o['v'] ) && ( $o['v']['Length'] ?? null ) instanceof ULJ_Pdf_Ref ) {
				$len = $this->get( $o['v']['Length'] );
				if ( is_int( $len ) && $o['s'][0] + $len <= strlen( $d ) ) {
					$this->objs[ $num ]['s'] = array( $o['s'][0], $o['s'][0] + $len, true );
				}
			}
		}

		// Objects packed inside object streams.
		foreach ( $this->objs as $num => $o ) {
			if ( ! is_array( $o['v'] ) || '/ObjStm' !== ( $o['v']['Type'] ?? '' ) ) {
				continue;
			}
			$raw = $this->stream( $num );
			if ( null === $raw ) {
				continue;
			}
			$first = (int) $this->get( $o['v']['First'] ?? 0 );
			$count = (int) $this->get( $o['v']['N'] ?? 0 );
			$nums  = preg_split( '/\s+/', trim( substr( $raw, 0, $first ) ) );
			for ( $k = 0; $k < $count; $k++ ) {
				$on = (int) ( $nums[ 2 * $k ] ?? 0 );
				if ( isset( $this->objs[ $on ] ) ) {
					continue;
				}
				$p                 = $first + (int) ( $nums[ 2 * $k + 1 ] ?? 0 );
				$this->objs[ $on ] = array( 'v' => self::parse( $raw, $p ), 's' => null );
			}
		}
	}

	private function get( $v ) {
		$guard = 0;
		while ( $v instanceof ULJ_Pdf_Ref && $guard++ < 32 ) {
			$v = isset( $this->objs[ $v->n ] ) ? $this->objs[ $v->n ]['v'] : null;
		}
		return $v;
	}

	private function stream( $num ) {
		$o = $this->objs[ $num ] ?? null;
		if ( ! $o || ! $o['s'] ) {
			return null;
		}
		$raw = substr( $this->data, $o['s'][0], $o['s'][1] - $o['s'][0] );
		if ( ! $o['s'][2] ) {
			$raw = preg_replace( '/\r?\n$/', '', $raw );
		}
		$filter  = is_array( $o['v'] ) ? $this->get( $o['v']['Filter'] ?? null ) : null;
		$filters = is_array( $filter ) ? $filter : ( $filter ? array( $filter ) : array() );
		foreach ( $filters as $f ) {
			$f = $this->get( $f );
			if ( '/FlateDecode' !== $f && '/Fl' !== $f ) {
				return null; // Images and other encodings carry no text we can use.
			}
			$out = @gzuncompress( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false === $out ) {
				$out = @gzinflate( substr( $raw, 2 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			if ( false === $out ) {
				return null;
			}
			$raw = $out;
		}
		return $raw;
	}

	private static function is_list( $a ) {
		return array() === $a || array_keys( $a ) === range( 0, count( $a ) - 1 );
	}

	/* ----- pages ----- */

	private function pages() {
		$pages = array();
		$root  = null;
		foreach ( $this->objs as $o ) {
			if ( is_array( $o['v'] ) && '/Catalog' === ( $o['v']['Type'] ?? '' ) ) {
				$root = $o['v'];
			}
		}
		if ( $root ) {
			$this->walk( $this->get( $root['Pages'] ?? null ), array(), $pages, 0 );
		}
		if ( ! $pages ) {
			ksort( $this->objs );
			foreach ( $this->objs as $o ) {
				if ( is_array( $o['v'] ) && '/Page' === ( $o['v']['Type'] ?? '' ) ) {
					$pages[] = array( $o['v'], $this->get( $o['v']['Resources'] ?? array() ) );
				}
			}
		}
		return $pages;
	}

	private function walk( $node, $res, &$pages, $depth ) {
		if ( ! is_array( $node ) || $depth > 30 || count( $pages ) > 50 ) {
			return;
		}
		if ( isset( $node['Resources'] ) ) {
			$res = $this->get( $node['Resources'] );
		}
		if ( '/Page' === ( $node['Type'] ?? '' ) ) {
			$pages[] = array( $node, $res );
			return;
		}
		$kids = $this->get( $node['Kids'] ?? array() );
		foreach ( is_array( $kids ) ? $kids : array() as $kid ) {
			$this->walk( $this->get( $kid ), $res, $pages, $depth + 1 );
		}
	}

	public function text() {
		$out = array();
		foreach ( $this->pages() as $page ) {
			list( $node, $res ) = $page;
			$res      = is_array( $res ) ? $res : array();
			$fontdict = $this->get( $res['Font'] ?? null );
			$fonts    = array();
			foreach ( is_array( $fontdict ) ? $fontdict : array() as $name => $ref ) {
				$fonts[ $name ] = $this->font( $ref );
			}
			$c    = $node['Contents'] ?? null;
			$list = array();
			if ( $c instanceof ULJ_Pdf_Ref ) {
				$cv   = $this->get( $c );
				$list = ( is_array( $cv ) && self::is_list( $cv ) ) ? $cv : array( $c );
			} elseif ( is_array( $c ) ) {
				$list = $c;
			}
			$data = '';
			foreach ( $list as $ref ) {
				if ( $ref instanceof ULJ_Pdf_Ref ) {
					$s = $this->stream( $ref->n );
					if ( null !== $s ) {
						$data .= $s . "\n";
					}
				}
			}
			$out[] = $this->lines( $this->chunks( $data, $fonts ) );
		}
		return trim( implode( "\n\n", $out ) );
	}

	/* ----- fonts ----- */

	private function font( $ref ) {
		$key = $ref instanceof ULJ_Pdf_Ref ? 'r' . $ref->n : md5( serialize( $ref ) );
		if ( isset( $this->fonts[ $key ] ) ) {
			return $this->fonts[ $key ];
		}
		$f    = $this->get( $ref );
		$info = array( 'two' => false, 'map' => array(), 'w' => array(), 'dw' => 500 );
		if ( is_array( $f ) ) {
			if ( '/Type0' === ( $f['Subtype'] ?? '' ) ) {
				$info['two'] = true;
				$desc        = $this->get( $f['DescendantFonts'] ?? null );
				$d0          = is_array( $desc ) ? $this->get( $desc[0] ?? null ) : null;
				if ( is_array( $d0 ) ) {
					$info['dw'] = (float) $this->get( $d0['DW'] ?? 1000 );
					$w          = $this->get( $d0['W'] ?? array() );
					$w          = is_array( $w ) ? array_values( $w ) : array();
					$k          = 0;
					while ( $k < count( $w ) ) {
						$c1   = (int) $this->get( $w[ $k ] );
						$next = $this->get( $w[ $k + 1 ] ?? null );
						if ( is_array( $next ) ) {
							foreach ( array_values( $next ) as $o => $width ) {
								$info['w'][ $c1 + $o ] = (float) $this->get( $width );
							}
							$k += 2;
						} else {
							$c2    = min( (int) $next, $c1 + 65535 );
							$width = (float) $this->get( $w[ $k + 2 ] ?? 0 );
							for ( $c = $c1; $c <= $c2; $c++ ) {
								$info['w'][ $c ] = $width;
							}
							$k += 3;
						}
					}
				}
			} else {
				$first  = (int) $this->get( $f['FirstChar'] ?? 0 );
				$widths = $this->get( $f['Widths'] ?? array() );
				foreach ( is_array( $widths ) ? array_values( $widths ) : array() as $o => $width ) {
					$info['w'][ $first + $o ] = (float) $this->get( $width );
				}
			}
			if ( ( $f['ToUnicode'] ?? null ) instanceof ULJ_Pdf_Ref ) {
				$cmap = $this->stream( $f['ToUnicode']->n );
				if ( null !== $cmap ) {
					$info['map'] = self::cmap( $cmap );
				}
			}
		}
		$this->fonts[ $key ] = $info;
		return $info;
	}

	private static function cmap( $s ) {
		$map = array();
		if ( preg_match_all( '/beginbfchar(.*?)endbfchar/s', $s, $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $block, $pairs, PREG_SET_ORDER );
				foreach ( $pairs as $p ) {
					$map[ hexdec( $p[1] ) ] = self::utf16( $p[2] );
				}
			}
		}
		if ( preg_match_all( '/beginbfrange(.*?)endbfrange/s', $s, $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]*>|\[[^\]]*\])/', $block, $ranges, PREG_SET_ORDER );
				foreach ( $ranges as $r ) {
					$lo = hexdec( $r[1] );
					$hi = hexdec( $r[2] );
					if ( $hi < $lo || $hi - $lo > 65535 ) {
						continue;
					}
					if ( '[' === $r[3][0] ) {
						preg_match_all( '/<([0-9A-Fa-f]*)>/', $r[3], $list );
						foreach ( $list[1] as $o => $hex ) {
							$map[ $lo + $o ] = self::utf16( $hex );
						}
					} else {
						$hex    = substr( $r[3], 1, -1 );
						$hex    = str_pad( $hex, max( 4, strlen( $hex ) ), '0', STR_PAD_LEFT );
						$prefix = substr( $hex, 0, -4 );
						$base   = hexdec( substr( $hex, -4 ) );
						for ( $c = $lo; $c <= $hi; $c++ ) {
							$map[ $c ] = self::utf16( $prefix . sprintf( '%04X', $base + $c - $lo ) );
						}
					}
				}
			}
		}
		return $map;
	}

	private static function utf16( $hex ) {
		if ( '' === $hex ) {
			return '';
		}
		$len = (int) ceil( strlen( $hex ) / 4 ) * 4;
		$bin = (string) hex2bin( str_pad( $hex, $len, '0', STR_PAD_LEFT ) );
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $bin, 'UTF-8', 'UTF-16BE' );
		}
		return (string) @iconv( 'UTF-16BE', 'UTF-8//IGNORE', $bin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	private static function cp1252( $byte ) {
		static $cache = array();
		if ( ! isset( $cache[ $byte ] ) ) {
			$c               = ord( $byte );
			$cache[ $byte ] = $c < 128 ? $byte : (string) @iconv( 'Windows-1252', 'UTF-8//IGNORE', $byte ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return $cache[ $byte ];
	}

	/* ----- drawing text ----- */

	private static function mul( $a, $b ) {
		return array(
			$a[0] * $b[0] + $a[1] * $b[2],
			$a[0] * $b[1] + $a[1] * $b[3],
			$a[2] * $b[0] + $a[3] * $b[2],
			$a[2] * $b[1] + $a[3] * $b[3],
			$a[4] * $b[0] + $a[5] * $b[2] + $b[4],
			$a[4] * $b[1] + $a[5] * $b[3] + $b[5],
		);
	}

	/**
	 * Every piece of text on the page with where it starts and ends.
	 */
	private function chunks( $data, $fonts ) {
		$chunks = array();
		$stack  = array();
		$ctm    = array( 1, 0, 0, 1, 0, 0 );
		$saved  = array();
		$tm     = $ctm;
		$tlm    = $ctm;
		$font   = array( 'two' => false, 'map' => array(), 'w' => array(), 'dw' => 500 );
		$st     = array( 'fs' => 1.0, 'tc' => 0.0, 'tw' => 0.0, 'th' => 1.0 );
		$tl     = 0.0;
		$i      = 0;
		$n      = strlen( $data );
		$guard  = 0;
		while ( $i < $n && $guard++ < 2000000 ) {
			$tok = self::parse( $data, $i, false );
			if ( ! ( $tok instanceof ULJ_Pdf_Op ) ) {
				$stack[] = $tok;
				continue;
			}
			$a     = $stack;
			$stack = array();
			switch ( $tok->op ) {
				case 'q':
					$saved[] = $ctm;
					break;
				case 'Q':
					if ( $saved ) {
						$ctm = array_pop( $saved );
					}
					break;
				case 'cm':
					if ( count( $a ) >= 6 ) {
						$ctm = self::mul( array_map( 'floatval', array_slice( $a, -6 ) ), $ctm );
					}
					break;
				case 'BT':
					$tm  = array( 1, 0, 0, 1, 0, 0 );
					$tlm = $tm;
					break;
				case 'Tf':
					$name     = $a[0] ?? '';
					$font     = ( is_string( $name ) && isset( $fonts[ substr( $name, 1 ) ] ) ) ? $fonts[ substr( $name, 1 ) ] : $font;
					$st['fs'] = (float) ( $a[1] ?? 1 );
					break;
				case 'Tc':
					$st['tc'] = (float) ( $a[0] ?? 0 );
					break;
				case 'Tw':
					$st['tw'] = (float) ( $a[0] ?? 0 );
					break;
				case 'Tz':
					$st['th'] = (float) ( $a[0] ?? 100 ) / 100;
					break;
				case 'TL':
					$tl = (float) ( $a[0] ?? 0 );
					break;
				case 'Td':
				case 'TD':
					$ty = (float) ( $a[1] ?? 0 );
					if ( 'TD' === $tok->op ) {
						$tl = -$ty;
					}
					$tlm = self::mul( array( 1, 0, 0, 1, (float) ( $a[0] ?? 0 ), $ty ), $tlm );
					$tm  = $tlm;
					break;
				case 'Tm':
					if ( count( $a ) >= 6 ) {
						$tm  = array_map( 'floatval', array_slice( $a, -6 ) );
						$tlm = $tm;
					}
					break;
				case 'T*':
					$tlm = self::mul( array( 1, 0, 0, 1, 0, -$tl ), $tlm );
					$tm  = $tlm;
					break;
				case "'":
				case '"':
					$tlm = self::mul( array( 1, 0, 0, 1, 0, -$tl ), $tlm );
					$tm  = $tlm;
					if ( '"' === $tok->op ) {
						$st['tw'] = (float) ( $a[0] ?? 0 );
						$st['tc'] = (float) ( $a[1] ?? 0 );
					}
					$this->show( array( end( $a ) ), $font, $st, $tm, $ctm, $chunks );
					break;
				case 'Tj':
					$this->show( array( end( $a ) ), $font, $st, $tm, $ctm, $chunks );
					break;
				case 'TJ':
					$arg = end( $a );
					$this->show( is_array( $arg ) ? $arg : array(), $font, $st, $tm, $ctm, $chunks );
					break;
				case 'ID':
					// Inline image data: jump past it.
					if ( preg_match( '/\sEI(?=[\s]|$)/', $data, $m, PREG_OFFSET_CAPTURE, $i ) ) {
						$i = $m[0][1] + 3;
					} else {
						$i = $n;
					}
					break;
			}
		}
		return $chunks;
	}

	private function show( $items, $font, $st, &$tm, $ctm, &$chunks ) {
		foreach ( $items as $item ) {
			if ( is_int( $item ) || is_float( $item ) ) {
				$tm = self::mul( array( 1, 0, 0, 1, -$item / 1000 * $st['fs'] * $st['th'], 0 ), $tm );
				continue;
			}
			if ( ! ( $item instanceof ULJ_Pdf_Str ) ) {
				continue;
			}
			$bytes = $item->s;
			$text  = '';
			$adv   = 0.0;
			$step  = $font['two'] ? 2 : 1;
			$len   = strlen( $bytes );
			for ( $k = 0; $k + $step <= $len; $k += $step ) {
				$code = $font['two'] ? ( ord( $bytes[ $k ] ) << 8 ) | ord( $bytes[ $k + 1 ] ) : ord( $bytes[ $k ] );
				if ( isset( $font['map'][ $code ] ) ) {
					$text .= $font['map'][ $code ];
				} elseif ( ! $font['two'] ) {
					$text .= self::cp1252( $bytes[ $k ] );
				}
				$w    = $font['w'][ $code ] ?? ( $font['two'] ? $font['dw'] : 500 );
				$adv += ( $w / 1000 * $st['fs'] + $st['tc'] + ( ( ! $font['two'] && 32 === $code ) ? $st['tw'] : 0 ) ) * $st['th'];
			}
			$m0   = self::mul( $tm, $ctm );
			$x0   = $m0[4];
			$y    = $m0[5];
			$size = abs( $st['fs'] * sqrt( $m0[2] * $m0[2] + $m0[3] * $m0[3] ) );
			$tm   = self::mul( array( 1, 0, 0, 1, $adv, 0 ), $tm );
			$m1   = self::mul( $tm, $ctm );
			if ( '' !== trim( $text ) ) {
				$chunks[] = array( 'x' => $x0, 'x1' => $m1[4], 'y' => $y, 'size' => max( 1.0, $size ), 't' => $text );
			}
		}
	}

	/**
	 * Arrange text pieces into lines, top to bottom and left to right.
	 */
	private function lines( $chunks ) {
		if ( ! $chunks ) {
			return '';
		}
		usort( $chunks, function ( $a, $b ) {
			return $b['y'] <=> $a['y'] ?: $a['x'] <=> $b['x'];
		} );
		$lines = array();
		foreach ( $chunks as $c ) {
			$last = count( $lines ) - 1;
			if ( $last >= 0 && abs( $lines[ $last ]['y'] - $c['y'] ) <= max( 2.0, 0.35 * min( $c['size'], $lines[ $last ]['size'] ) ) ) {
				$lines[ $last ]['c'][] = $c;
			} else {
				$lines[] = array( 'y' => $c['y'], 'size' => $c['size'], 'c' => array( $c ) );
			}
		}
		$out    = '';
		$prev_y = null;
		foreach ( $lines as $line ) {
			usort( $line['c'], function ( $a, $b ) {
				return $a['x'] <=> $b['x'];
			} );
			$text = '';
			$end  = null;
			foreach ( $line['c'] as $c ) {
				if ( null !== $end ) {
					$gap = $c['x'] - $end;
					if ( $gap > 2.5 * $c['size'] ) {
						$text = rtrim( $text ) . "\t";
					} elseif ( $gap > 0.15 * $c['size'] && ' ' !== substr( $text, -1 ) && ' ' !== $c['t'][0] ) {
						$text .= ' ';
					}
				}
				$text .= $c['t'];
				$end   = max( (float) $end, $c['x1'] );
			}
			if ( null !== $prev_y && $prev_y - $line['y'] > 1.9 * $line['size'] ) {
				$out .= "\n";
			}
			$out   .= rtrim( $text ) . "\n";
			$prev_y = $line['y'];
		}
		return $out;
	}
}

/* ------------------------------------------------------------------ */
/* Understanding the text                                              */
/* ------------------------------------------------------------------ */

/**
 * Pull the job details out of an advert's text.
 *
 * Returns [ 'fields' => [location, pay, ...], 'sections' => [about, duties, about_you, offer, summary],
 *           'apply' => text of "How to apply", 'recognised' => bool ].
 */
function ulj_parse_advert( $text ) {
	$labels = array(
		'job title'            => 'title',
		'position title'       => 'title',
		'job details'          => '',
		'area'                 => 'area',
		'department'           => 'area',
		'job type'             => 'type',
		'employment type'      => 'type',
		'location'             => 'location',
		'pay'                  => 'pay',
		'salary'               => 'pay',
		'pay rate'             => 'pay',
		'hours'                => 'hours',
		'start date'           => 'start_date',
		'applications close'   => 'closing',
		'closing date'         => 'closing',
		'short summary'        => 'summary',
		'summary'              => 'summary',
		'about the role'       => 'about',
		'the role'             => 'about',
		'key responsibilities' => 'duties',
		'responsibilities'     => 'duties',
		'about you'            => 'about_you',
		'what we offer'        => 'offer',
		'how to apply'         => 'apply',
	);
	// Longest labels first so "Job type" wins over shorter matches.
	uksort( $labels, function ( $a, $b ) {
		return strlen( $b ) - strlen( $a );
	} );
	$detail_keys = array( 'title', 'area', 'type', 'location', 'pay', 'hours', 'start_date', 'closing' );

	$found   = array();
	$current = null;
	$lines   = preg_split( '/\r\n|\r|\n/', (string) $text );
	foreach ( $lines as $raw ) {
		// Bullets: symbol-font glyphs and common bullet characters at the start become "• ".
		$line = preg_replace( '/^\s*(?:[\x{E000}-\x{F8FF}\x{2022}\x{25CF}\x{25AA}\x{25E6}\x{2023}\x{2043}\x{F0B7}\-\*·o](?=\s))\s*/u', "\u{2022} ", $raw );
		$line = preg_replace( '/[\x{E000}-\x{F8FF}]/u', '', $line );
		$plain = trim( $line );

		if ( preg_match( '/^(How to use this template|UNE Life is an equal opportunity)/i', $plain ) ) {
			$current = 'how' === strtolower( substr( $plain, 0, 3 ) ) ? '_skip' : null;
			continue;
		}

		$matched = false;
		foreach ( $labels as $label => $key ) {
			$len = strlen( $label );
			if ( 0 !== strncasecmp( $plain, $label, $len ) ) {
				continue;
			}
			$rest = substr( $plain, $len );
			$is_detail = in_array( $key, $detail_keys, true );
			// The label must be the whole line, or be followed by a colon, a tab/wide gap, or (in the details table) a space.
			if ( '' === $rest || preg_match( '/^\s*:/', $rest ) || preg_match( '/^(\t|\s{2,})/', $rest ) || ( $is_detail && ( null === $current || in_array( $current, $detail_keys, true ) || '' === $current ) && preg_match( '/^\s/', $rest ) ) ) {
				$current = $key;
				$rest    = trim( preg_replace( '/^\s*:\s*/', '', $rest ) );
				if ( '' !== $key && ! isset( $found[ $key ] ) ) {
					$found[ $key ] = array();
				}
				if ( '' !== $key && '' !== $rest ) {
					$found[ $key ][] = $rest;
				}
				$matched = true;
				break;
			}
		}
		if ( $matched || null === $current || '_skip' === $current || '' === $current ) {
			continue;
		}
		$found[ $current ][] = '' === $plain ? '' : $line;
	}
	unset( $found['_skip'] );

	$clean_value = function ( $lines ) {
		$v = trim( preg_replace( '/\s+/u', ' ', implode( ' ', array_filter( $lines, 'strlen' ) ) ) );
		$v = rtrim( $v, " ,;" );
		// Untouched template hints are not real values.
		if ( preg_match( '/^e\.g\.|^Casual\s*\/\s*Part-time\s*\/|^One or two sentences|^What the job is/i', $v ) ) {
			return '';
		}
		return $v;
	};

	$fields = array();
	foreach ( array( 'title', 'area', 'type', 'location', 'pay', 'hours', 'start_date' ) as $key ) {
		$fields[ $key ] = isset( $found[ $key ] ) ? $clean_value( $found[ $key ] ) : '';
	}
	$fields['closing_date'] = isset( $found['closing'] ) ? ulj_parse_date( $clean_value( $found['closing'] ) ) : '';

	$sections = array();
	foreach ( array( 'summary', 'about' ) as $key ) {
		$sections[ $key ] = isset( $found[ $key ] ) ? ulj_join_paragraphs( $found[ $key ] ) : '';
		if ( preg_match( '/^(One or two sentences|What the job is)/i', $sections[ $key ] ) ) {
			$sections[ $key ] = '';
		}
	}
	foreach ( array( 'duties', 'about_you', 'offer' ) as $key ) {
		$sections[ $key ] = isset( $found[ $key ] ) ? ulj_join_list( $found[ $key ] ) : '';
	}

	$apply = isset( $found['apply'] ) ? trim( preg_replace( '/\s+/u', ' ', implode( ' ', $found['apply'] ) ) ) : '';
	if ( $apply ) {
		$fields += ulj_parse_apply_text( $apply );
		if ( ! $fields['closing_date'] && preg_match( '/\bby\s+((?:[A-Za-z]+day,?\s+)?\d{1,2}(?:st|nd|rd|th)?\s+[A-Za-z]+\s+\d{4}|\d{1,2}\/\d{1,2}\/\d{2,4})/', $apply, $m ) ) {
			$fields['closing_date'] = ulj_parse_date( $m[1] );
		}
	}

	$recognised = (bool) array_intersect( array_keys( $found ), array( 'about', 'duties', 'about_you', 'offer', 'pay', 'hours', 'location', 'summary' ) );
	return array(
		'fields'     => array_filter( $fields, 'strlen' ),
		'sections'   => $sections,
		'recognised' => $recognised,
	);
}

/**
 * Lines wrapped in the document become one paragraph; blank lines separate paragraphs.
 */
function ulj_join_paragraphs( $lines ) {
	$paras = array( '' );
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			if ( '' !== end( $paras ) ) {
				$paras[] = '';
			}
			continue;
		}
		$k            = count( $paras ) - 1;
		$paras[ $k ] .= ( '' === $paras[ $k ] ? '' : ' ' ) . $line;
	}
	return trim( implode( "\n\n", array_filter( $paras, 'strlen' ) ) );
}

/**
 * One item per bullet. When there are bullets, a line without one continues the item above.
 */
function ulj_join_list( $lines ) {
	$has_bullets = (bool) preg_grep( "/^\s*\u{2022}/u", $lines );
	$items       = array();
	foreach ( $lines as $line ) {
		$line   = trim( $line );
		$bullet = 0 === strpos( $line, "\u{2022}" );
		$line   = trim( preg_replace( "/^\u{2022}\s*/u", '', $line ) );
		if ( '' === $line ) {
			continue;
		}
		if ( preg_match( '/^e\.g\./i', $line ) ) {
			continue; // Untouched template example.
		}
		if ( $has_bullets && ! $bullet && $items ) {
			$items[ count( $items ) - 1 ] .= ' ' . $line;
		} else {
			$items[] = $line;
		}
	}
	return implode( "\n", $items );
}

/**
 * Australian-style dates ("Friday 19 December 2026", "19/12/2026", "19 Dec 2026") to Y-m-d.
 */
function ulj_parse_date( $text ) {
	$text = trim( preg_replace( '/^[A-Za-z]+day,?\s+/i', '', (string) $text ) );
	$text = preg_replace( '/(\d)(st|nd|rd|th)\b/i', '$1', $text );
	if ( preg_match( '/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})$/', $text, $m ) ) {
		$year = strlen( $m[3] ) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
		return checkdate( (int) $m[2], (int) $m[1], $year ) ? sprintf( '%04d-%02d-%02d', $year, $m[2], $m[1] ) : '';
	}
	foreach ( array( 'j F Y', 'j M Y', 'F j Y', 'F j, Y', 'Y-m-d' ) as $format ) {
		$d = DateTime::createFromFormat( '!' . $format, $text );
		if ( $d ) {
			return $d->format( 'Y-m-d' );
		}
	}
	return '';
}

/**
 * Email, who to address it to and contact details from the "How to apply" paragraph.
 */
function ulj_parse_apply_text( $apply ) {
	$out    = array( 'apply_email' => '', 'apply_to' => '', 'contact_name' => '', 'contact_phone' => '', 'contact_email' => '' );
	$email  = '[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+';
	$parts  = preg_split( '/(?=Questions about the role|Enquiries|For more information)/i', $apply, 2 );
	$howto  = $parts[0];
	$asking = $parts[1] ?? '';
	if ( preg_match( '/' . $email . '/', $howto, $m ) ) {
		$out['apply_email'] = rtrim( $m[0], '.' );
	}
	if ( preg_match( '/addressed to\s+(.+?)(?:,?\s+by\s|,?\s+before\s|\.\s|\.$|$)/i', $howto, $m ) ) {
		$out['apply_to'] = trim( $m[1], " ,." );
	}
	if ( $asking ) {
		if ( preg_match( '/Contact\s+(.+?)\s+(?:on|at|via)\s/i', $asking, $m ) ) {
			$out['contact_name'] = trim( $m[1], ' ,' );
		}
		if ( preg_match( '/(\+?\d[\d\s()\-]{3,}\d)/', $asking, $m ) ) {
			$out['contact_phone'] = trim( $m[1] );
		}
		if ( preg_match( '/' . $email . '/', $asking, $m ) ) {
			$out['contact_email'] = rtrim( $m[0], '.' );
		}
	}
	foreach ( $out as $k => $v ) {
		if ( preg_match( '/^(name|phone|email|jobs@unelife\.com\.au|Name, Job title|closing date)$/i', $v ) && 'apply_email' !== $k ) {
			$out[ $k ] = ''; // Untouched template words.
		}
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Filling in the job                                                  */
/* ------------------------------------------------------------------ */

/**
 * Read the advert file and fill in the job.
 *
 * Job details are only filled where they are empty, so anything typed on the form or in the
 * editor wins. The description is replaced when $replace_description is true or it is empty.
 * Returns the names of the details that were filled in (empty array when nothing could be read).
 */
function ulj_import_advert( $job_id, $file, $replace_description = false ) {
	$text = ulj_advert_text( $file );
	if ( '' === trim( $text ) ) {
		return array();
	}
	$parsed = ulj_parse_advert( $text );
	$filled = array();
	$labels = ulj_fields();

	foreach ( $parsed['fields'] as $key => $value ) {
		if ( ! isset( $labels[ $key ] ) ) {
			continue;
		}
		if ( '' !== (string) get_post_meta( $job_id, '_ulj_' . $key, true ) ) {
			continue;
		}
		$value = ulj_sanitize_field( $labels[ $key ][1], $value );
		if ( '' !== $value ) {
			update_post_meta( $job_id, '_ulj_' . $key, $value );
			$filled[] = $labels[ $key ][0];
		}
	}

	// Area and job type when the advert names an existing one and none is set.
	foreach ( array( 'area' => 'ulj_department', 'type' => 'ulj_type' ) as $key => $tax ) {
		if ( empty( $parsed['fields'][ $key ] ) || ulj_term_slugs( $job_id, $tax ) ) {
			continue;
		}
		$term = get_term_by( 'name', $parsed['fields'][ $key ], $tax );
		if ( $term ) {
			wp_set_object_terms( $job_id, array( (int) $term->term_id ), $tax );
			$filled[] = 'area' === $key ? __( 'Area', 'unelife-job-board' ) : __( 'Job type', 'unelife-job-board' );
		}
	}

	$post   = get_post( $job_id );
	$update = array( 'ID' => $job_id );
	$s      = $parsed['sections'];
	if ( $parsed['recognised'] ) {
		$content = ulj_template_content( array(
			'about'     => $s['about'],
			'duties'    => $s['duties'],
			'about_you' => $s['about_you'],
			'offer'     => $s['offer'],
		) );
	} else {
		// Not our template: use the advert's own words as the description.
		$content = esc_html( mb_substr( trim( preg_replace( "/[ \t]+/", ' ', $text ) ), 0, 20000 ) );
	}
	$current = $post ? trim( wp_strip_all_tags( $post->post_content ) ) : '';
	$excerpt = $post ? trim( $post->post_excerpt ) : '';
	if ( $content && ( $replace_description || '' === $current || $current === $excerpt ) ) {
		$update['post_content'] = $content;
		$filled[]               = __( 'Description', 'unelife-job-board' );
	}
	if ( '' === $excerpt && $s['summary'] ) {
		$update['post_excerpt'] = $s['summary'];
		$filled[]               = __( 'Short summary', 'unelife-job-board' );
	}
	if ( count( $update ) > 1 ) {
		wp_update_post( $update );
	}
	return $filled;
}
