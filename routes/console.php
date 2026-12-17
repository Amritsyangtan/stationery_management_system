<?php

use Illuminate\Support\Facades\Schedule;

// हरेक रात stock र खाता मिलान, बिहान alert, बेलुका दैनिक सारांश, रातमा backup
Schedule::command('shop:reconcile')->dailyAt('01:00');
Schedule::command('shop:alerts')->dailyAt('08:00');
Schedule::command('shop:daily-summary')->dailyAt('20:30');
Schedule::command('shop:backup')->dailyAt('02:00');
Schedule::command('shop:clean-held-bills')->dailyAt('03:00');
