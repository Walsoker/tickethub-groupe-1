<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetPublishedEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EventDetailResource;

class EventController extends Controller
{
    public function show(int $event, GetPublishedEvent $action): EventDetailResource
    {
        return EventDetailResource::make($action->handle($event));
    }
}
