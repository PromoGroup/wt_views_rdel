<?php

namespace Drupal\wt_views_rdel\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;
/* for get all wids */
	use Drupal\views\Views;
	use Symfony\Component\HttpFoundation\JsonResponse;
	use Symfony\Component\HttpFoundation\Request;
	use Drupal\Component\Utility\Crypt;

class RecordsDeleteBatchController extends ControllerBase {

  /**
   * Starts deletion of watchdog records.
   */
  public function start($token){ $store = \Drupal::service('tempstore.private')->get('wt_views_rdel'); $data = $store->get($token);

    if(empty($data['wids'])){ $this->messenger()->addError('No records found for deletion.');
      return new RedirectResponse(Url::fromRoute('dblog.overview')->toString());
    }

    $store->delete($token);

    $operations = [];
    foreach($data['wids'] as $wid){ $operations[] = [ 'Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::deleteWid', [$wid], ]; }

    batch_set([ 'title' => 'Deleting watchdog records', 'operations' => $operations,
      'finished' => 'Drupal\wt_views_rdel\Controller\RecordsDeleteBatchController::finished', 'init_message' => 'Preparing deletion...',
      'progress_message' => 'Deleted @current of @total records.', 'error_message' => 'An error occurred during deletion.',
    ]);

    return batch_process($data['destination']);
  }

  /**
   * Deletes one watchdog record.
   */
  public static function deleteWid($wid, &$context){
    $deleted = \Drupal::database()->delete('watchdog')->condition('wid', $wid)->execute();
    $context['results']['deleted'] = ($context['results']['deleted'] ?? 0) + $deleted;
  }

  /**
   * Reports deletion results.
   */
  public static function finished($success, $results, $operations){
    if($success){ \Drupal::messenger()->addStatus('Deleted ' . ($results['deleted'] ?? 0) . ' watchdog records.');
    } else { \Drupal::messenger()->addError('Watchdog deletion was not completed.'); }
  }

	/**
	 * Returns all WIDs matching the current View filters.
	 */
	public function getWids(Request $request){ $data = json_decode($request->getContent(), TRUE);
		if(empty($data['view_id']) || empty($data['display_id'])){ return new JsonResponse(['error' => 'Missing View parameters.'], 400); }
		$view = Views::getView($data['view_id']);
		if(!$view || !$view->access($data['display_id'])){ return new JsonResponse(['error' => 'View access denied.'], 403); }
		$view->setDisplay($data['display_id']); $view->setExposedInput($data['exposed_input'] ?? []);

		// Disable pager to retrieve all matching records.
		$view->display_handler->setOption('pager', [ 'type' => 'none', 'options' => [], ]);
		$view->execute();

		$wids = []; foreach($view->result as $row){ if(isset($row->wid)){ $wids[] = (int) $row->wid; } }

		return new JsonResponse(['wids' => $wids]);
	}

	/**
	 * Queues selected watchdog records for Batch API deletion.
	 */
	public function queueSelected(Request $request){ $data = json_decode($request->getContent(), TRUE);
		if(empty($data['wids']) || !is_array($data['wids'])){ return new JsonResponse(['error' => 'No records selected.'], 400); }
		
		/*$wids = array_values(array_unique(
			array_filter( array_map('intval', $data['wids']),
				function ($wid){ return $wid > 0; }
		)));*/
		/* validate IDs as int */ $wids = [];
		foreach($data['wids'] as $wid){
			if ( (!is_int($wid) && (!is_string($wid) || !ctype_digit($wid)))
				|| filter_var($wid, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === FALSE
			){ return new JsonResponse(['error' => 'Invalid WID.'], 400); }
			$wids[] = (int) $wid;
		}
		
		$wids = array_values(array_unique($wids));
		if(empty($wids)){ return new JsonResponse(['error' => 'No valid WIDs.'], 400); }

		$destination = $data['destination'] ?? '';
		if(!is_string($destination) || strpos($destination, '/') !== 0 || strpos($destination, '//') === 0){
			$destination = Url::fromRoute('dblog.overview')->toString();
		}

		$token = Crypt::randomBytesBase64(16);
		\Drupal::service('tempstore.private')->get('wt_views_rdel')->set($token, [ 'wids' => $wids, 'destination' => $destination, ]);

		$batchUrl = Url::fromRoute('wt_views_rdel.batch', [ 'token' => $token, ])->toString();
		return new JsonResponse(['url' => $batchUrl]);
	}

}