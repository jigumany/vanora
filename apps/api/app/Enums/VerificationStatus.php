<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case MoreInformationRequired = 'more_information_required';
}
