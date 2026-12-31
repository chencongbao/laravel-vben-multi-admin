<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Security;

use Illuminate\Mail\Mailable;

final class RecoveryMail extends Mailable
{
    public function __construct(private string $panel, #[\SensitiveParameter] private string $code) {}

    public function build(): self
    {
        return $this->subject($this->panel.' · 密码重置 / Password reset')->html('<p>'.e($this->panel).'</p><p>请在找回密码页面输入以下重置码，15 分钟内有效。请勿转发。若非本人操作，请忽略此邮件。</p><p>Enter this code on the password recovery page within 15 minutes. Do not share it. Ignore this email if you did not request it.</p><strong>'.$this->code.'</strong>');
    }
}
