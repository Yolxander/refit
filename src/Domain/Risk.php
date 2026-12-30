<?php

namespace Refit\Domain;

enum Risk: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
