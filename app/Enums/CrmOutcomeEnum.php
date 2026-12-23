<?php

namespace App\Enums;

/** What came out of one follow-up step. NOTE is writing something down without contacting anyone. */
enum CrmOutcomeEnum: string
{
    case REACHED = 'REACHED';
    case CONFIRMED = 'CONFIRMED';
    case MESSAGED = 'MESSAGED';
    case NO_ANSWER = 'NO_ANSWER';
    case NOTE = 'NOTE';
}
