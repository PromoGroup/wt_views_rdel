<?php

namespace Drupal\wt_views_rdel\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;
/* for get all wids */
	use Drupal\views\Views;
	use Symfony\Component\HttpFoundation\JsonResponse;
	use Symfony\Component\HttpFoundation\Request;

class RecordsDeleteBatchController extends ControllerBase {

  /**
   * Starts deletion of watchdog records.
   */
  public function start($token) { $store = \Drupal::service('tempstore.private')->get('wt_views_rdel'); $data = $store->get($token);

    if (empty($data['wids'])) { $this->messenger()->addError('No records found for deletion.');
      return new RedirectResponse(Url::fromRoute('dblog.overview')->toString());
    }

    $store->delete($token);

    $operations = [];
    foreach ($data['wids'] as $wid) { $operations[] = [ 'Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::deleteWid', [$wid], ]; }

    batch_set([ 'title' => 'Deleting watchdog records', 'operations' => $operations,
      'finished' => 'Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::finished', 'init_message' => 'Preparing deletion...',
      'progress_message' => 'Deleted @current of @total records.', 'error_message' => 'An error occurred during deletion.',
    ]);

    return batch_process($data['destination']);
  }

  /**
   * Deletes one watchdog record.
   */
  public static function deleteWid($wid, &$context) {
    $deleted = \Drupal::database()->delete('watchdog')->condition('wid', $wid)->execute();
    $context['results']['deleted'] = ($context['results']['deleted'] ?? 0) + $deleted;
  }

  /**
   * Reports deletion results.
   */
  public static function finished($success, $results, $operations) {
    if ($success) { \Drupal::messenger()->addStatus('Deleted ' . ($results['deleted'] ?? 0) . ' watchdog records.');
    } else { \Drupal::messenger()->addError('Watchdog deletion was not completed.'); }
  }

	/**
	 * Returns all WIDs matching the current View filters.
	 */
	public function getWids(Request $request) {
		$data = json_decode($request->getContent(), TRUE);

		if (empty($data['view_id']) || empty($data['display_id'])) { return new JsonResponse(['error' => 'Missing View parameters.'], 400); }

		$view = Views::getView($data['view_id']);

		if (!$view || !$view->access($data['display_id'])) { return new JsonResponse(['error' => 'View access denied.'], 403); }

		$view->setDisplay($data['display_id']); $view->setExposedInput($data['exposed_input'] ?? []);

		// Disable pager to retrieve all matching records.
		$view->display_handler->setOption('pager', [ 'type' => 'none', 'options' => [], ]);

		$view->execute();

		$wids = [];
		foreach ($view->result as $row) { if (isset($row->wid)) { $wids[] = (int) $row->wid; } }

		return new JsonResponse(['wids' => $wids]);
	}

}