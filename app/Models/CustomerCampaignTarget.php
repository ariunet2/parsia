<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_campaign_id', 'customer_id', 'follow_up_id'])]
class CustomerCampaignTarget extends Model
{
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(CustomerCampaign::class, 'customer_campaign_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(CustomerFollowUp::class, 'follow_up_id');
    }
}
