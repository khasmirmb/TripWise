# TripWise

## Scheduled jobs

Keep this running in its own terminal, next to the web server:

```
php artisan schedule:work
```

| Command | Runs | What it does |
| --- | --- | --- |
| `app:notify-users` | every minute | Emails paid passengers a reminder 3 hours before departure |
| `app:expire-bookings` | every 5 minutes | Cancels unpaid bookings whose hold ran out (30 minutes online, 24 hours at the counter, or departure) and frees their seats |
| `app:complete-sailings` | every 5 minutes | Marks sailings that have arrived as Completed |

Each command can also be run once by hand, for example `php artisan app:expire-bookings`.
