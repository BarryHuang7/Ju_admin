<?php

// declare(strict_types=1);

// namespace App\Task;

// use Throwable;
// use Hyperf\Crontab\Annotation\Crontab;
// use Hyperf\DbConnection\Db;
// use Hyperf\Di\Annotation\Inject;
// use App\Service\LoggerService;

// class ExpiredPointsClearanceDailyTask
// {
    // #[Inject]
    // protected LoggerService $loggerService;

    // #[Crontab(name: "DailyTask", rule: "0 2 * * *", callback: "execute", memo: "每天凌晨2点执行")]
    // public function execute(): void
    // {
    //     // 每天清理过期的积分
    //     $this->loggerService->info('过期积分清理任务开始');
    // }
// }
