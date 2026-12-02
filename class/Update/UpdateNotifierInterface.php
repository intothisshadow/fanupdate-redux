<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — UpdateNotifierInterface
 *
 * Contract for telling the site owner that a newer release exists. Email is
 * the only implementation (UpdateEmailNotifier); UpdateManager depends on
 * this interface so it can be unit tested without sending mail.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

interface UpdateNotifierInterface
{
    /** Returns true when the notification was handed off for delivery. Must not throw. */
    public function notifyUpdateAvailable(ReleaseInfo $release, string $installedVersion): bool;
}
