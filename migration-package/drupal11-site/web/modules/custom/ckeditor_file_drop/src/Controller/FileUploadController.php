<?php

namespace Drupal\ckeditor_file_drop\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for handling file uploads from CKEditor drag and drop.
 */
class FileUploadController extends ControllerBase {

  /**
   * Returns a CSRF token for the upload endpoint.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the token.
   */
  public function getToken() {
    $token = \Drupal::csrfToken()->get('ckeditor_file_drop_upload');
    return new JsonResponse(['token' => $token]);
  }

  /**
   * Check if a file already exists.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with exists status.
   */
  public function checkFile(Request $request) {
    $filename = $request->query->get('filename');
    
    if (!$filename) {
      return new JsonResponse(['error' => 'No filename provided'], 400);
    }
    
    // Sanitize filename.
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    
    // Get current user info for path.
    $current_user = \Drupal::currentUser();
    $account = \Drupal\user\Entity\User::load($current_user->id());
    
    if (!$account) {
      return new JsonResponse(['error' => 'User not found'], 403);
    }
    
    $uid = $current_user->id();
    $username = $account->getAccountName();
    
    // Determine upload path based on role.
    if (in_array('administrator', $current_user->getRoles())) {
      $upload_path = 'public://admin/' . $username;
    }
    else {
      $upload_path = 'public://users/user' . $uid;
    }
    
    $destination = $upload_path . '/' . $filename;
    $file_system = \Drupal::service('file_system');
    
    // Check if file exists.
    $real_path = $file_system->realpath($destination);
    $exists = $real_path && file_exists($real_path);
    
    return new JsonResponse([
      'exists' => $exists,
      'filename' => $filename,
    ]);
  }

  /**
   * Validates CSRF token.
   */
  private function validateCsrf(Request $request): bool {
    $token = $request->headers->get('X-CSRF-Token') ?: $request->request->get('csrf_token');
    return !empty($token) && \Drupal::csrfToken()->validate($token, 'ckeditor_file_drop_upload');
  }

  /**
   * Validates whether an IP address is internal, private, or reserved (SSRF protection).
   */
  private function isPrivateOrReservedIp(string $ip): bool {
    return !filter_var(
      $ip,
      FILTER_VALIDATE_IP,
      FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
  }

  /**
   * Checks if SVG content contains potentially dangerous scripts/handlers.
   */
  private function isSvgSafe(string $content): bool {
    if (preg_match('/<script[\s>]/i', $content)) {
      return FALSE;
    }
    if (preg_match('/(?:on\w+|xlink:href|href)\s*=\s*["\']?\s*(?:javascript:|data:text\/html)/i', $content)) {
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Handles the file upload.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the file URL or error.
   */
  public function upload(Request $request) {
    // Validate CSRF token.
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $file = $request->files->get('upload');
    $action = $request->request->get('action', 'rename'); // 'replace' or 'rename'
    
    if (!$file) {
      return new JsonResponse(['error' => 'No file uploaded'], 400);
    }

    // Limit file size to 50MB.
    $max_size = 50 * 1024 * 1024;
    if ($file->getSize() > $max_size) {
      return new JsonResponse(['error' => 'File exceeds maximum allowed size (50MB)'], 400);
    }
    
    // Get current user info for path.
    $current_user = \Drupal::currentUser();
    $account = \Drupal\user\Entity\User::load($current_user->id());
    
    if (!$account) {
      return new JsonResponse(['error' => 'User not found'], 403);
    }
    
    $uid = $current_user->id();
    $username = $account->getAccountName();
    
    // Determine upload path based on role (matching IMCE config).
    if (in_array('administrator', $current_user->getRoles())) {
      $upload_path = 'public://admin/' . $username;
    }
    else {
      $upload_path = 'public://users/user' . $uid;
    }
    
    // Prepare directory.
    $file_system = \Drupal::service('file_system');
    if (!$file_system->prepareDirectory($upload_path, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
      return new JsonResponse(['error' => 'Could not create upload directory'], 500);
    }
    
    // Get original filename and sanitize it.
    $original_name = $file->getClientOriginalName();
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $original_name);
    
    // Check file extension.
    $allowed_extensions = 'jpg jpeg png gif webp bmp svg pdf doc docx xls xlsx ppt pptx odt ods odp txt rtf csv zip tar gz 7z rar mp3 mp4 avi mov wmv flv wav ogg webm';
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    
    if (!in_array($extension, explode(' ', $allowed_extensions))) {
      return new JsonResponse(['error' => 'File type not allowed: ' . $extension], 400);
    }

    // Sanitize SVG if uploaded.
    if ($extension === 'svg') {
      $svg_content = file_get_contents($file->getRealPath());
      if ($svg_content !== FALSE && !$this->isSvgSafe($svg_content)) {
        return new JsonResponse(['error' => 'SVG file contains unsafe scripts or event handlers'], 400);
      }
    }
    
    // Build destination path.
    $destination = $upload_path . '/' . $filename;
    
    // Handle filename conflicts based on action.
    if ($action === 'replace') {
      // Delete existing file entity if it exists.
      $existing_files = \Drupal::entityTypeManager()
        ->getStorage('file')
        ->loadByProperties(['uri' => $destination]);
      foreach ($existing_files as $existing_file) {
        // This will also delete the physical file if it exists.
        $existing_file->delete();
      }
      
      // Also try to delete the physical file directly (in case entity was missing).
      $real_path = $file_system->realpath($destination);
      if ($real_path && file_exists($real_path)) {
        @unlink($real_path);
      }
      
      $final_destination = $destination;
    }
    else {
      // Rename with number suffix if exists.
      $final_destination = $file_system->getDestinationFilename($destination, FileSystemInterface::EXISTS_RENAME);
    }
    
    try {
      // Move uploaded file to destination.
      $moved_file = $file_system->move($file->getRealPath(), $final_destination);
      
      if (!$moved_file) {
        return new JsonResponse(['error' => 'Failed to save file'], 500);
      }
      
      // Create file entity.
      $file_entity = File::create([
        'uri' => $moved_file,
        'uid' => $current_user->id(),
        'status' => 1,
        'filename' => basename($moved_file),
      ]);
      $file_entity->save();
      
      // Generate URL.
      $url = \Drupal::service('file_url_generator')->generateAbsoluteString($moved_file);
      
      // Check if it's an image.
      $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
      $is_image = in_array($extension, $image_extensions);
      
      // Return appropriate response.
      if ($is_image) {
        // For images, CKEditor expects this format.
        return new JsonResponse([
          'url' => $url,
          'uploaded' => 1,
          'fileName' => basename($moved_file),
        ]);
      }
      else {
        // For non-images, return info to create a link.
        return new JsonResponse([
          'url' => $url,
          'uploaded' => 1,
          'fileName' => basename($moved_file),
          'isFile' => TRUE,
        ]);
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('ckeditor_file_drop')->error('File upload error: @message', ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'Upload failed: ' . $e->getMessage()], 500);
    }
  }

  /**
   * Downloads a remote image and saves it locally.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object containing the image URL.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the local file URL or error.
   */
  public function uploadRemote(Request $request) {
    // Validate CSRF token.
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $remote_url = $request->request->get('url');
    
    if (!$remote_url) {
      return new JsonResponse(['error' => 'No URL provided'], 400);
    }
    
    // Validate URL
    if (!filter_var($remote_url, FILTER_VALIDATE_URL)) {
      return new JsonResponse(['error' => 'Invalid URL'], 400);
    }
    
    // Only allow http/https
    $scheme = parse_url($remote_url, PHP_URL_SCHEME);
    if (!in_array($scheme, ['http', 'https'])) {
      return new JsonResponse(['error' => 'Only HTTP/HTTPS URLs allowed'], 400);
    }

    // SSRF Prevention: Validate host and ensure it does not resolve to private/reserved IPs
    $host = parse_url($remote_url, PHP_URL_HOST);
    if (!$host || in_array(strtolower($host), ['localhost', '127.0.0.1', '0.0.0.0', '::1', 'docker', 'db', 'whisper', 'ollama'])) {
      return new JsonResponse(['error' => 'Access to internal or private hosts is prohibited'], 400);
    }

    $ip = gethostbyname($host);
    if ($ip === $host || $this->isPrivateOrReservedIp($ip)) {
      return new JsonResponse(['error' => 'Access to internal or private IP address is prohibited'], 400);
    }
    
    // Get current user info for path.
    $current_user = \Drupal::currentUser();
    $account = \Drupal\user\Entity\User::load($current_user->id());
    
    if (!$account) {
      return new JsonResponse(['error' => 'User not found'], 403);
    }
    
    $uid = $current_user->id();
    $username = $account->getAccountName();
    
    // Determine upload path based on role.
    if (in_array('administrator', $current_user->getRoles())) {
      $upload_path = 'public://admin/' . $username;
    }
    else {
      $upload_path = 'public://users/user' . $uid;
    }
    
    // Prepare directory.
    $file_system = \Drupal::service('file_system');
    if (!$file_system->prepareDirectory($upload_path, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
      return new JsonResponse(['error' => 'Could not create upload directory'], 500);
    }
    
    try {
      // Download the image
      $client = \Drupal::httpClient();
      $response = $client->get($remote_url, [
        'timeout' => 30,
        'headers' => [
          'User-Agent' => 'Mozilla/5.0 (compatible; Drupal Image Downloader)',
        ],
      ]);
      
      $content = $response->getBody()->getContents();
      $content_type = $response->getHeaderLine('Content-Type');
      
      // Determine extension from content type
      $extension_map = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/svg+xml' => 'svg',
      ];
      
      $extension = 'jpg'; // default
      foreach ($extension_map as $mime => $ext) {
        if (strpos($content_type, $mime) !== false) {
          $extension = $ext;
          break;
        }
      }
      
      // Also try to get extension from URL
      $url_path = parse_url($remote_url, PHP_URL_PATH);
      if ($url_path) {
        $url_ext = strtolower(pathinfo($url_path, PATHINFO_EXTENSION));
        if (in_array($url_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'])) {
          $extension = $url_ext;
        }
      }
      
      // Generate filename
      $filename = 'remote_' . time() . '_' . substr(md5($remote_url), 0, 8) . '.' . $extension;
      $destination = $upload_path . '/' . $filename;
      
      // Save file
      $saved_file = $file_system->saveData($content, $destination, FileSystemInterface::EXISTS_RENAME);
      
      if (!$saved_file) {
        return new JsonResponse(['error' => 'Failed to save image'], 500);
      }
      
      // Create file entity.
      $file_entity = File::create([
        'uri' => $saved_file,
        'uid' => $current_user->id(),
        'status' => 1,
        'filename' => basename($saved_file),
      ]);
      $file_entity->save();
      
      // Generate URL.
      $url = \Drupal::service('file_url_generator')->generateAbsoluteString($saved_file);
      
      return new JsonResponse([
        'url' => $url,
        'uploaded' => 1,
        'fileName' => basename($saved_file),
      ]);
    }
    catch (\Exception $e) {
      \Drupal::logger('ckeditor_file_drop')->error('Remote image download error: @message', ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'Failed to download image: ' . $e->getMessage()], 500);
    }
  }

}
