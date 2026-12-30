<?php

namespace Refit\Domain;

enum Category: string
{
    case Security = 'security';
    case Database = 'database';
    case Architecture = 'architecture';
    case Reliability = 'reliability';
    case Testing = 'testing';
    case Hygiene = 'hygiene';
    case Style = 'style';
}
