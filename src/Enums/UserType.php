<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Enums;

enum UserType: int
{
    case Admin = 1;
    case Merchant = 2;
    case MerchantAgent = 3;
    case Funder = 4;
    case FunderAgent = 5;
}
