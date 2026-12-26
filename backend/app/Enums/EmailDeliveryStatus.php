<?php

namespace App\Enums;

enum EmailDeliveryStatus: string
{
    /** The mail server took the message. This does not prove that it reached the inbox. */
    case Accepted = 'accepted';
    case Failed = 'failed';
    /** No mail server is set up, so nothing left the CRM. */
    case NotSent = 'not_sent';
}
