<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title')</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head><body class="bg-slate-100 p-4 text-slate-800 dark:bg-slate-900 dark:text-slate-100"><main>@yield('content')</main>@stack('scripts')</body></html>
