<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Settings;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class PanelMailer
{
    public static function config(string $scope): ?array
    {
        $c = Models\Settings\MailSetting::query()->toBase()->where('scope', $scope)->value('config');

        return $c === null ? null : json_decode(Crypt::decryptString($c), true, 16, JSON_THROW_ON_ERROR);
    }

    public static function save(string $scope, #[\SensitiveParameter] array $data): void
    {
        $old = self::config($scope);
        $config = array_intersect_key($data, array_flip(['host', 'port', 'username', 'secret', 'from', 'name', 'enabled']));
        $config['host'] = strtolower($config['host']);
        if (empty($config['secret'])) {
            if (! $old || $old['host'] !== $config['host'] || $old['port'] !== $config['port'] || $old['username'] !== $config['username']) {
                throw new Denied('smtp_credentials_required', 422);
            }
            $config['secret'] = $old['secret'];
        }
        Models\Settings\MailSetting::query()->toBase()->updateOrInsert(['scope' => $scope], ['config' => Crypt::encryptString(json_encode($config, JSON_THROW_ON_ERROR))]);
    }

    protected function resolve(string $host): string
    {
        // Pin the validated address for this connection; verify TLS against the original hostname.
        $ip = gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            throw new Denied('smtp_destination_denied', 502);
        }

        return $ip;
    }

    public function send(#[\SensitiveParameter] array $config, #[\SensitiveParameter] string $to, string $subject, #[\SensitiveParameter] string $body): void
    {
        $host = $config['host'];
        $ip = $this->resolve($host);
        $transport = new EsmtpTransport($ip, $config['port'], $config['port'] === 465);
        $transport->setRequireTls(true);
        $transport->setAutoTls(true);
        $stream = $transport->getStream();
        if (! $stream instanceof SocketStream) {
            throw new \RuntimeException('Invalid SMTP transport');
        }
        $stream->setTimeout(8);
        $stream->setStreamOptions(['ssl' => ['peer_name' => $host, 'verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false, 'SNI_enabled' => true]]);
        $transport->setUsername($config['username']);
        $transport->setPassword($config['secret']);
        $message = (new Email)->from(new Address($config['from'], $config['name']))->to($to)->subject($subject)->text($body);
        if (! $transport->send($message)) {
            throw new Denied('smtp_failed', 502);
        }
    }
}
