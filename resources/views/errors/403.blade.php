@php
    $role = auth()->user()?->role();
    [$title, $text] = match (true) {
        auth()->guest() => ['You cannot open this page', 'It is not open to everyone, or the link has expired.'],
        $role === null => ['Your account has no role yet', 'Ask an administrator to give you one under Team and roles, then sign in again.'],
        default => ['This page is for another job', 'You are signed in as ' . $role['label'] . ', which does not include it. If you need it for your work, ask an administrator to change your role.'],
    };
@endphp
@include('errors.layout', ['code' => 403])
