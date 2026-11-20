<?php

namespace Drupal\eln_ai_config\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Receives a rendered Plotly PNG data URI from logged-in users and saves it
 * as a permanent Drupal file so CKEditor 5 posts/comments retain the chart.
 */
class ChartUploadController extends ControllerBase {

  /**
   * Handles POST /api/eln/upload-chart-image.
   */
  public function upload(Request $request): JsonResponse {
    $account = $this->currentUser();
    if ($account->isAnonymous()) {
      return new JsonResponse(['error' => 'Authentication required.'], 403);
    }

    $payload = json_decode((string) $request->getContent(), TRUE);
    $data_uri = is_array($payload) ? (string) ($payload['image'] ?? '') : '';
    if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=\s]+)$/', $data_uri, $m)) {
      return new JsonResponse(['error' => 'Invalid PNG data URI.'], 400);
    }

    $binary = base64_decode($m[1], TRUE);
    if ($binary === FALSE || strlen($binary) === 0 || strlen($binary) > 5 * 1024 * 1024) {
      return new JsonResponse(['error' => 'Invalid or oversized PNG image.'], 400);
    }

    // Verify genuine PNG image headers.
    $info = @getimagesizefromstring($binary);
    if (!$info || ($info['mime'] ?? '') !== 'image/png') {
      return new JsonResponse(['error' => 'Uploaded data is not a valid PNG image.'], 400);
    }

    /** @var \Drupal\Core\File\FileSystemInterface $file_system */
    $file_system = \Drupal::service('file_system');
    $directory = 'public://ai_charts';
    $file_system->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

    $filename = sprintf('chart_u%d_%d_%s.png', (int) $account->id(), time(), bin2hex(random_bytes(4)));
    $uri = $file_system->saveData($binary, $directory . '/' . $filename, FileExists::Rename);
    if (!$uri) {
      return new JsonResponse(['error' => 'Failed to save chart image.'], 500);
    }

    $file = File::create([
      'uri' => $uri,
      'filename' => basename($uri),
      'status' => 1,
      'uid' => (int) $account->id(),
    ]);
    $file->setPermanent();
    $file->save();

    $url = \Drupal::service('file_url_generator')->generateString($uri);
    return new JsonResponse(['url' => $url, 'fid' => (int) $file->id()]);
  }

}
