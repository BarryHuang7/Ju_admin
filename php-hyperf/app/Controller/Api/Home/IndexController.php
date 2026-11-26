<?php

declare(strict_types=1);

namespace App\Controller\Api\Home;

use App\Controller\AbstractController;
use App\Service\UtilsService;
use App\Service\Api\Home\IndexService;
use Hyperf\Di\Annotation\Inject;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;

class IndexController extends AbstractController
{
    #[Inject]
    protected UtilsService $utilsService;

    #[Inject]
    protected IndexService $indexService;

    /**
     * 获取访客记录
     */
    public function guestRecord(): PsrResponseInterface
    {
        $result = $this->indexService->guestRecord();
        return $this->returnData($result);
    }

    /**
     * 获取今日访客数
     */
    public function getVisitorNumber(): PsrResponseInterface
    {
        $result = $this->indexService->getVisitorNumber();
        return $this->returnData($result);
    }
}
