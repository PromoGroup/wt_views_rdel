<?php

namespace Drupal\wt_views_rdel\Plugin\views\area;

use Drupal\views\Plugin\views\area\AreaPluginBase;

/**
 * @ViewsArea("wt_views_rdel_filtered")
 */
class RecordsDeleteFiltered extends AreaPluginBase {
	/**
	* Use twig template in header
	*/
	public function render($empty = FALSE) { //drupal_set_message('class RecordsDeleteHeader');
		return [ '#theme' => 'wt_views_rdel_filtered', ]; /*file \templates\viewsRecodeFiltered.html.twig*/
	}
	/**
	* Attach PHP without twig-filter. Off.
	*/
	public function __render($empty = FALSE) { //drupal_set_message('class RecordsDeleteHeader');
		ob_start();
			include drupal_get_path('module', 'wt_views_rdel') . '/files/viewsRecodeFiltered.php';
		$output = ob_get_clean();
		/*v.simple*/ //return [ '#markup' => $output, ];
		return [ '#text' => $output,
				 '#type' => 'processed_text', '#format' => 'full_html', /* v.full HTML */
				 '#attached' => [ 'library' => [ 'wt_views_recode/wt_views_rdel', ], ],
				];
	}

}