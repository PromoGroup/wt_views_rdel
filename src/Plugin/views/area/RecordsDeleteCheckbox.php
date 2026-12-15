<?php

namespace Drupal\wt_views_rdel\Plugin\views\area;

use Drupal\views\Plugin\views\area\AreaPluginBase;

/**
 * @ViewsArea("wt_views_rdel_checkbox")
 */
class RecordsDeleteCheckbox extends AreaPluginBase {
	/**
	* Use twig template in header
	*/
	public function render($empty = FALSE) {
		//return [ '#theme' => 'wt_views_rdel_checkbox', ]; /*file \templates\rdelCheckbox.html.twig*/
		return [ '#theme' => 'wt_views_rdel_checkbox', '#view_id' => $this->view->storage->id(), '#display_id' => $this->view->current_display,
				 '#total_rows' => $this->view->total_rows, ];
	}

}