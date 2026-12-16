<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum PlayerQueueAdminAction: string
{
    case RemoveEntry = 'remove_entry';
    case RemoveIpAddress = 'remove_ip_address';
}
