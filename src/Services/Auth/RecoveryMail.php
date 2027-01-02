<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Illuminate\Mail\Mailable;

final class RecoveryMail extends Mailable
{
    public function __construct(private string $panel, #[\SensitiveParameter] private string $code, private ?string $language = null) {}

    public function build(): self
    {
        return $this->subject($this->panel.' · '.Messages::get('resetTitle', [], $this->language))->html('<p>'.e($this->panel).'</p><p>'.e(Messages::get('resetBody', [], $this->language)).'</p><strong>'.e($this->code).'</strong>');
    }
}
