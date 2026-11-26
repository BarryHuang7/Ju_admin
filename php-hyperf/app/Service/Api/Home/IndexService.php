<?php

declare(strict_types=1);

namespace App\Service\Api\Home;

use App\Model\LoginInfo;
use App\Constants\HomeCode;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Redis\Redis;
use Hyperf\DbConnection\Db;

class IndexService
{
    #[Inject]
    protected Redis $redis;

    /**
     * 获取访客记录
     */
    public function guestRecord(): array
    {
        $guestRecord = $this->redis->get(HomeCode::GUEST_RECORD);

        if (!$guestRecord) {
            $year = date('Y');
            $month = date('m');
            $day = date('d');
            $where_month = $year.'-'.$month;
            $data = array(
                // 当前年月
                'month' => $where_month,
                'xAxis' => array(),
                'series' => array()
            );
            // x轴的值
            $xAxis = array();
            // y轴的值
            $series = array();
    
            for ($i = 1; $i <= $day; $i ++) {
                $xAxis[] = $month.'-'.($i <= 9 ? '0'.$i : $i);
                $series[] = 0;
            }
    
            $LoginInfo = LoginInfo::query()
                ->select(
                    DB::raw("date_format(date, '%m-%d') as day"),
                    DB::raw('count(DISTINCT ip) as number')
                )
                ->where('member_id', '!=', 1)
                ->where('date', '>=', $where_month.'-01')
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->toArray();
    
            if (count($LoginInfo) > 0) {
                foreach ($LoginInfo as $item) {
                    $key = $this->getDayNumber($item['day']);
    
                    if ($key) {
                        $series[$key] = $item['number'];
                    }
                }
            } else {
                // 当月查询不到访客记录时，给默认值
                if (count($xAxis) > 0) {
                    foreach ($xAxis as $k => $x) {
                        $series[$k] = 0;
                    }
                }
            }
    
            $data['xAxis'] = $xAxis;
            $data['series'] = $series;
    
            $this->redis->set(HomeCode::GUEST_RECORD, json_encode($data, JSON_UNESCAPED_UNICODE), HomeCode::EXPIRY_TIME);
        } else {
            $data = json_decode($guestRecord, true);
        }

        return $data;
    }

    /**
     * 获取天数
     */
    private function getDayNumber(string $monthDay) {
        // 分割字符串
        $parts = explode('-', $monthDay);
        
        // 确保有日期部分
        if (isset($parts[1])) {
            $day = $parts[1];
            // 去掉前导零
            $day = ltrim($day, '0');
            // 处理空字符串或 '0' 的情况
            return $day === '' ? '1' : (int) $day - 1;
        }
        
        return '';
    }

    /**
     * 获取今日访客数
     */
    public function getVisitorNumber(): array
    {
        $visitorNumber = $this->redis->get(HomeCode::VISITOR_NUMBER);

        if (!$visitorNumber) {
            $date = date('Y-m-d');

            $number = LoginInfo::query()
                ->where('date', $date)
                ->where('member_id', '!=', 1)
                ->distinct('ip')
                ->count('ip');

            // 累计访客
            $cumulativeNumber = LoginInfo::query()
                ->where('member_id', '!=', 1)
                ->distinct('ip')
                ->count('ip');

            $data = [
                'number' => $number,
                'cumulativeNumber' => $cumulativeNumber
            ];

            $this->redis->set(HomeCode::VISITOR_NUMBER, json_encode($data, JSON_UNESCAPED_UNICODE), HomeCode::EXPIRY_TIME);
        } else {
            $data = json_decode($visitorNumber, true);
        }

        return $data;
    }
}
