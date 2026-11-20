<?php

namespace Drupal\eln_ai_config\Plugin\Mail;

use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\MailInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends Drupal emails via Gmail App Password or custom SMTP using Symfony Mailer.
 */
#[Mail(
  id: 'eln_smtp_mail',
  label: new TranslatableMarkup('AiELN Gmail / SMTP Mailer'),
  description: new TranslatableMarkup('Sends lab notifications and system emails via Gmail SMTP or custom SMTP server.'),
)]
class ElnSmtpMail implements MailInterface {

  /**
   * {@inheritdoc}
   */
  public function format(array $message): array {
    $message['body'] = implode("\n\n", array_map(
      fn($line) => is_string($line) ? $line : (string) $line,
      $message['body']
    ));
    return $message;
  }

  /**
   * {@inheritdoc}
   */
  public function mail(array $message): bool {
    $cfg = \Drupal::config('eln_ai_config.mail');
    $enabled = (bool) $cfg->get('enabled');
    $host = trim((string) ($cfg->get('host') ?: 'smtp.gmail.com'));
    $port = (int) ($cfg->get('port') ?: 587);
    $encryption = (string) ($cfg->get('encryption') ?: 'tls');
    $username = trim((string) $cfg->get('username'));
    $password = (string) $cfg->get('password');
    $from_name = trim((string) ($cfg->get('from_name') ?: 'AiELN Lab Notification'));

    if (!$enabled || $host === '' || $username === '' || $password === '') {
      \Drupal::logger('eln_ai_config')->warning('AiELN SMTP mail attempted while SMTP is disabled or incomplete.');
      return FALSE;
    }

    try {
      $scheme = ($encryption === 'ssl' || $port === 465) ? 'smtps' : 'smtp';
      $dsn = sprintf(
        '%s://%s:%s@%s:%d',
        $scheme,
        rawurlencode($username),
        rawurlencode($password),
        $host,
        $port
      );

      $transport = Transport::fromDsn($dsn);
      $mailer = new Mailer($transport);

      $email = (new Email())
        ->from(new Address($username, $from_name))
        ->subject((string) ($message['subject'] ?? 'AiELN Notification'));

      $recipients = array_filter(array_map('trim', explode(',', (string) ($message['to'] ?? ''))));
      if (empty($recipients)) {
        return FALSE;
      }
      foreach ($recipients as $to) {
        $email->addTo($to);
      }

      $body = (string) ($message['body'] ?? '');
      $content_type = strtolower((string) ($message['headers']['Content-Type'] ?? ''));
      if (str_contains($content_type, 'text/html') || strip_tags($body) !== $body) {
        $email->html($body);
        $email->text(trim(strip_tags($body)));
      }
      else {
        $email->text($body);
      }

      $mailer->send($email);
      return TRUE;
    }
    catch (\Throwable $e) {
      \Drupal::logger('eln_ai_config')->error('SMTP send failed: @msg', ['@msg' => $e->getMessage()]);
      return FALSE;
    }
  }

}
