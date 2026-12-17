<?php

namespace App\Domains\Intelligence\Enums;

enum AnalysisStatus: string
{
    case Pending = 'pending';
    case PreparingImages = 'preparing_images';
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case RequiresReview = 'requires_review';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
