import { defineStore } from 'pinia';
import { ref } from 'vue';
import { useUserStore } from '@/store/modules/user';
import { useGobangStore } from '@/store/modules/gobang';

export const useWebSocketStore = defineStore('app-websocket', () => {
  const ws = ref<WebSocket | null>(null);
  const timer = ref<number | null>(null);
  const userStore = useUserStore();
  const gobang = useGobangStore();

  const {
    setRooms,
    setRoomsPlayerCount,
    setCurrentRoom,
    handleRestart,
    setRoomsExitRoom,
    setCurrentPlayerReady,
    setGameStart,
    setBoard,
    setWinnerInfo,
    setSurrenderRequest,
  } = gobang;

  const connect = (token: string) => {
    if (!token) {
      return;
    }
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      return;
    }
    if (ws.value) {
      ws.value.close();
    }
    ws.value = new WebSocket(`wss://hjpl.cn/websocket?token=${token}`);
    if (ws.value) {
      timer.value = window.setInterval(() => {
        if (ws.value && ws.value.readyState === WebSocket.OPEN) {
          ws.value.send('ping');
        }
      }, 20000);

      ws.value.onopen = () => {};

      ws.value.onmessage = handleMessage;
      ws.value.onerror = () => {};
      ws.value.onclose = () => {
        clearTimer();
      };
    }
  };

  const clearTimer = () => {
    if (timer.value !== null) {
      clearInterval(timer.value);
      timer.value = null;
    }
  };

  const getUserInfo = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'getMemberInfo',
        params: {
          memberId: 0,
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  const handleMessage = (msg: MessageEvent) => {
    const result = JSON.parse(msg.data);
    if (result?.code === 200) {
      const type = Number(result?.type) || 0;
      const data = result?.data || [];
      const message = result?.msg || '';

      // 支付
      if (type === 1) {
        if (data) {
          if (data.order_no) {
            window['$message'].success(`订单【${data.order_no}】 ${message}` || '支付成功');
          }
          if (data.change_points) {
            const points =
              Math.round((Number(userStore.info.points) + Number(data.change_points)) * 100) / 100;
            userStore.setUserPoints(points);
          }
        }
      }
      // 用户信息
      else if (type === 3) {
        if (data && data.points) {
          userStore.setUserPoints(data.points);
        }
      }
      // 五子棋-获取房间列表
      else if (type === 4) {
        if (data && data.room_list) {
          setRooms(data.room_list);
        }
      }
      // 五子棋-创建房间
      else if (type === 5) {
        if (data && data.room_info) {
          setCurrentRoom(data.room_info, 'black');
        }
      }
      // 五子棋-加入房间
      else if (type === 6) {
        if (data && data.room_info) {
          setCurrentRoom(data.room_info, 'white');
          setRoomsPlayerCount(data.room_info.room_number);
          handleRestart();
        }
      }
      // 五子棋-退出房间
      else if (type === 7) {
        if (data && data.room_number) {
          setRoomsExitRoom(data.room_number);
        }
      }
      // 五子棋-准备
      else if (type === 8) {
        if (data && data.room_number) {
          window['$message'].success('对方已经准备');
        } else {
          setCurrentPlayerReady();
        }
      }
      // 五子棋-开始
      else if (type === 9) {
        if (data && data.room_number) {
          setGameStart();
        }
      }
      // 五子棋-下棋落子
      else if (type === 10) {
        if (data && data.over === 0 && data?.row >= 0 && data?.col >= 0 && data.color) {
          setBoard(data.row, data.col, data.color);
        }
      }
      // 五子棋-认输申请
      else if (type === 11) {
        if (data && data.applicant) {
          setSurrenderRequest();
        }
      }
      // 五子棋-认输同意
      else if (type === 12) {
        if (data && data.over && data.winner_color) {
          if (data.over === 1) {
            setWinnerInfo(data.winner_color, 'surrender');
          }
        }
      }
      // 五子棋-下棋胜利
      else if (type === 13) {
        if (data && data.over && data.winner_color) {
          if (data.over === 1) {
            setWinnerInfo(data.winner_color, 'five');
          }
        }
      }
      // 五子棋-认输拒绝
      else if (type === 14) {
        if (data && data.room_number) {
          window['$message'].warning('对方决绝你的认输申请');
        }
      }
    } else {
      window['$message'].error(result?.msg || '系统报错，请联系管理员');
    }
  };

  const close = () => {
    clearTimer();
    if (ws.value) {
      ws.value.close();
    }
    ws.value = null;
  };

  return {
    ws,
    connect,
    getUserInfo,
    close,
  };
});
