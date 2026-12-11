<?php
/**
 * Results maths.
 *
 * Each version's conversion rate is treated as unknown, with a Beta
 * distribution built from its views and goals (a "Bayesian" view). From that we
 * work out the chance each version beats the original. It is easier to read
 * than a p-value, and it doesn't fall apart when people check results daily,
 * provided a minimum amount of data is required before naming a winner.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Stats {

	/**
	 * Natural log of the gamma function (Lanczos approximation), which PHP
	 * doesn't provide.
	 */
	public static function ln_gamma( $x ) {
		static $c = array(
			0.99999999999980993,
			676.5203681218851,
			-1259.1392167224028,
			771.32342877765313,
			-176.61502916214059,
			12.507343278686905,
			-0.13857109526572012,
			9.9843695780195716e-6,
			1.5056327351493116e-7,
		);
		if ( $x < 0.5 ) {
			return log( M_PI / sin( M_PI * $x ) ) - self::ln_gamma( 1 - $x );
		}
		$x -= 1;
		$a  = $c[0];
		$t  = $x + 7.5;
		for ( $i = 1; $i < 9; $i++ ) {
			$a += $c[ $i ] / ( $x + $i );
		}
		return 0.5 * log( 2 * M_PI ) + ( $x + 0.5 ) * log( $t ) - $t + log( $a );
	}

	public static function ln_beta( $a, $b ) {
		return self::ln_gamma( $a ) + self::ln_gamma( $b ) - self::ln_gamma( $a + $b );
	}

	/**
	 * Standard normal cumulative distribution (Abramowitz and Stegun 7.1.26).
	 */
	public static function normal_cdf( $z ) {
		$t    = 1 / ( 1 + 0.3275911 * abs( $z ) / M_SQRT2 );
		$poly = $t * ( 0.254829592 + $t * ( -0.284496736 + $t * ( 1.421413741 + $t * ( -1.453152027 + $t * 1.061405429 ) ) ) );
		$erf  = 1 - $poly * exp( -$z * $z / 2 );
		return $z >= 0 ? ( 1 + $erf ) / 2 : ( 1 - $erf ) / 2;
	}

	/**
	 * Chance that version B's true conversion rate is higher than A's.
	 *
	 * Uses the exact sum for Beta distributions (Evan Miller's formula) and a
	 * normal approximation once B has so many goals that the sum gets slow.
	 *
	 * @param int $views_a Views of A.
	 * @param int $goals_a Goals reached on A.
	 * @param int $views_b Views of B.
	 * @param int $goals_b Goals reached on B.
	 * @return float Between 0 and 1.
	 */
	public static function chance_to_beat( $views_a, $goals_a, $views_b, $goals_b ) {
		$goals_a = max( 0, min( (int) $goals_a, (int) $views_a ) );
		$goals_b = max( 0, min( (int) $goals_b, (int) $views_b ) );
		$alpha_a = 1 + $goals_a;
		$beta_a  = 1 + (int) $views_a - $goals_a;
		$alpha_b = 1 + $goals_b;
		$beta_b  = 1 + (int) $views_b - $goals_b;

		if ( $alpha_b > 20000 ) {
			$mean_a = $alpha_a / ( $alpha_a + $beta_a );
			$mean_b = $alpha_b / ( $alpha_b + $beta_b );
			$var_a  = $alpha_a * $beta_a / ( pow( $alpha_a + $beta_a, 2 ) * ( $alpha_a + $beta_a + 1 ) );
			$var_b  = $alpha_b * $beta_b / ( pow( $alpha_b + $beta_b, 2 ) * ( $alpha_b + $beta_b + 1 ) );
			return self::normal_cdf( ( $mean_b - $mean_a ) / sqrt( $var_a + $var_b ) );
		}

		$total = 0.0;
		$base  = self::ln_beta( $alpha_a, $beta_a );
		for ( $i = 0; $i < $alpha_b; $i++ ) {
			$total += exp(
				self::ln_beta( $alpha_a + $i, $beta_b + $beta_a )
				- log( $beta_b + $i )
				- self::ln_beta( 1 + $i, $beta_b )
				- $base
			);
		}
		return max( 0.0, min( 1.0, $total ) );
	}

	/**
	 * Everything the results screen shows for one test.
	 *
	 * @param array $counts   Letter => array( 'views' => int, 'goals' => int ).
	 * @param array $letters  The test's versions, original first.
	 * @param array $settings min_views, min_goals and confidence (in %).
	 * @return array {
	 *     @type array  $rows    Letter => views, goals, rate, uplift, chance (null for the original).
	 *     @type string $verdict collecting | winner | original | close.
	 *     @type string $winner  The winning letter, when there is one.
	 *     @type int    $need_views Views still needed by the version furthest behind.
	 *     @type int    $need_goals Goals still needed by the version furthest behind.
	 * }
	 */
	public static function summary( $counts, $letters, $settings ) {
		$min_views  = max( 0, (int) $settings['min_views'] );
		$min_goals  = max( 0, (int) $settings['min_goals'] );
		$confidence = max( 50, min( 99.9, (float) $settings['confidence'] ) ) / 100;

		$rows = array();
		foreach ( $letters as $letter ) {
			$views           = isset( $counts[ $letter ]['views'] ) ? (int) $counts[ $letter ]['views'] : 0;
			$goals           = isset( $counts[ $letter ]['goals'] ) ? min( $views, (int) $counts[ $letter ]['goals'] ) : 0;
			$revenue         = isset( $counts[ $letter ]['revenue'] ) ? (float) $counts[ $letter ]['revenue'] : 0.0;
			$rows[ $letter ] = array(
				'views'       => $views,
				'goals'       => $goals,
				'rate'        => $views ? $goals / $views : 0.0,
				'uplift'      => null,
				'chance'      => null,
				'revenue'     => $revenue,
				'per_visitor' => $views ? $revenue / $views : 0.0,
			);
		}

		$control = $rows['a'];
		foreach ( $rows as $letter => &$row ) {
			if ( 'a' === $letter ) {
				continue;
			}
			$row['chance'] = self::chance_to_beat( $control['views'], $control['goals'], $row['views'], $row['goals'] );
			$row['uplift'] = $control['rate'] > 0 ? ( $row['rate'] - $control['rate'] ) / $control['rate'] : null;
		}
		unset( $row );

		$need_views = 0;
		$need_goals = 0;
		foreach ( $rows as $row ) {
			$need_views = max( $need_views, $min_views - $row['views'] );
			$need_goals = max( $need_goals, $min_goals - $row['goals'] );
		}
		return self::verdict( $rows, $need_views, $need_goals, $confidence );
	}

	/**
	 * Names a winner from rows that already carry each challenger's chance of
	 * beating the original. Shared so every way of judging a test, such as on
	 * revenue, uses the same rules.
	 *
	 * @param array $rows       Letter => row with 'chance' (null for the original).
	 * @param int   $need_views Views still needed; above 0 means collecting.
	 * @param int   $need_goals Goals still needed; above 0 means collecting.
	 * @param float $confidence Between 0.5 and 0.999.
	 * @return array rows, verdict, winner, need_views, need_goals.
	 */
	public static function verdict( $rows, $need_views, $need_goals, $confidence ) {
		$result = array(
			'rows'       => $rows,
			'verdict'    => 'collecting',
			'winner'     => '',
			'need_views' => max( 0, (int) $need_views ),
			'need_goals' => max( 0, (int) $need_goals ),
		);
		if ( $need_views > 0 || $need_goals > 0 ) {
			return $result;
		}

		// The challenger most likely to beat the original.
		$best = '';
		foreach ( $rows as $letter => $row ) {
			if ( 'a' !== $letter && ( '' === $best || $row['chance'] > $rows[ $best ]['chance'] ) ) {
				$best = $letter;
			}
		}

		if ( $rows[ $best ]['chance'] >= $confidence ) {
			$result['verdict'] = 'winner';
			$result['winner']  = $best;
			return $result;
		}

		// The original wins when it is confidently ahead of every challenger.
		$original_ahead = true;
		foreach ( $rows as $letter => $row ) {
			if ( 'a' !== $letter && $row['chance'] > 1 - $confidence ) {
				$original_ahead = false;
			}
		}
		if ( $original_ahead ) {
			$result['verdict'] = 'original';
			$result['winner']  = 'a';
			return $result;
		}

		$result['verdict'] = 'close';
		return $result;
	}
}
