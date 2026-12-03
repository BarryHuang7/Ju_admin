import { defineStore } from 'pinia';
import { ref, reactive } from 'vue';
import { useUserStore } from '@/store/modules/user';

export const useGobangStore = defineStore('gobang', () => {
  type CurrentRoomType = {
    creator: number;
    room_number: number;
    room_name: string;
    black_player: number;
    black_player_fd: number;
    black_player_name: string;
    black_player_ready: number;
    white_player: number;
    white_player_fd: number;
    white_player_name: string;
    white_player_ready: number;
    room_state: string;
    created_at: number;
    current_turn: number;
    number_of_rounds: number;
    chessboard: [];
    last_move_time: number;
    application_for_surrender: number;
  };

  type WinnerInfoType = {
    show: boolean;
    winner: string;
    reason: string;
  };

  /**
   * websocket
   */
  const ws = ref<WebSocket | null>(null);
  /**
   * 房间列表
   */
  const rooms = ref([]);
  /**
   * 当前房间
   */
  const currentRoom = ref<CurrentRoomType | null>(null);
  /**
   * 当前玩家
   */
  const currentPlayer = reactive({
    id: 0,
    name: '未知玩家',
    color: '',
    ready: false,
  });
  /**
   * 棋盘状态: 15x15, 0空 1黑 2白
   */
  const board = ref(
    Array(15)
      .fill(0)
      .map(() => Array(15).fill(0))
  );
  /**
   * 当前轮到谁: 'black' 或 'white'
   */
  const turn = ref('black');
  /**
   * 游戏状态: 'waiting' | 'playing'
   */
  const gameStatus = ref('waiting');
  /**
   * 认输申请相关
   */
  const surrenderRequest = ref(false);
  /**
   * 胜利信息 { winner: 'black'|'white', reason: 'five'|'surrender' }
   */
  const winnerInfo = ref<WinnerInfoType>({ show: false, winner: '', reason: '' });
  /**
   * 最后一步的横坐标
   */
  const lastRow = ref<number | null>(null);
  /**
   * 最后一步的纵坐标
   */
  const lastCol = ref<number | null>(null);

  /**
   * 设置websocket
   * @param value websocket
   */
  const setWS = (value) => {
    ws.value = value;
  };

  /**
   * 设置当前玩家初始数据
   */
  const setCurrentPlayer = () => {
    const userStore = useUserStore();
    currentPlayer.id = userStore.info.member_id;
    currentPlayer.name = `[${userStore.info.member_name}]`;
  };

  /**
   * 设置房间列表
   */
  const setRooms = (roomList) => {
    rooms.value = roomList;
  };

  /**
   * 设置房间信息
   * @param roomInfo 房间信息
   */
  const setCurrentRoom = (roomInfo: CurrentRoomType, color: string) => {
    currentRoom.value = roomInfo;
    currentPlayer.color = color;
    currentPlayer.ready = false;
  };

  /**
   * 设置房间玩家人数
   * @param roomId 房间号
   */
  const setRoomsPlayerCount = (roomId) => {
    const room: any = rooms.value.find((r: any) => r.id === roomId);
    if (!room) return false;

    // 更新房间人数
    room.playerCount = Math.min(room.playerCount + 1, room.maxPlayers);
  };

  /**
   * 退出房间
   * @param roomId 房间号
   */
  const setRoomsExitRoom = (roomId) => {
    currentRoom.value = null;
    currentPlayer.color = '';
    currentPlayer.ready = false;

    handleRoomList();

    const room: any = rooms.value.find((r: any) => r.id === roomId);
    if (!room) return false;
    // 更新房间人数
    room.playerCount = Math.max(room.playerCount - 1, 0);
    room.status = 'waiting';

    if (room.playerCount === 0) {
      rooms.value = rooms.value.filter((r: any) => r.id !== roomId);
    }
  };

  /**
   * 设置准备
   */
  const setCurrentPlayerReady = () => {
    currentPlayer.ready = true;
  };

  /**
   * 游戏开始
   */
  const setGameStart = () => {
    gameStatus.value = 'playing';
    turn.value = 'black';
    window['$message'].success('游戏开始');
  };

  /**
   * 设置棋盘
   */
  const setBoard = (row: number, col: number, color: number) => {
    // 落子
    board.value[row][col] = color;
    // 换回合
    turn.value = color === 1 ? 'white' : 'black';
    // 最后一步
    lastRow.value = row;
    lastCol.value = col;
  };

  /**
   * 设置获胜
   */
  const setWinnerInfo = (color: number, reason: string) => {
    winnerInfo.value.show = true;
    winnerInfo.value.winner = color === 1 ? 'black' : 'white';
    winnerInfo.value.reason = reason;
  };

  /**
   * 设置请求弹窗
   */
  const setSurrenderRequest = () => {
    surrenderRequest.value = true;
  };

  /**
   * 获取房间列表
   */
  const handleRoomList = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'room_list',
          next_cursor: 0,
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 创建房间
   */
  const handleCreateRoom = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'create_room',
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 加入房间
   * @param roomId 房间号
   */
  const handleJoinRoom = (roomId) => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'join_room',
          room_number: roomId,
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 退出房间
   */
  const handleLeaveRoom = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'exit_room',
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 准备开始
   */
  const handleReady = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'ready',
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 棋盘点击
   * @param row 横坐标
   * @param col 纵坐标
   */
  const handleCellClick = (row: number, col: number) => {
    if (gameStatus.value !== 'playing') {
      return window['$message'].warning('游戏还未开始');
    }

    if (turn.value !== currentPlayer.color) {
      return window['$message'].warning('还未轮到你');
    }

    // 检查位置是否为空
    if (board.value[row][col] !== 0) return false;

    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'playing_chess',
          row: row,
          col: col,
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 认输申请
   */
  const handleSurrenderRequest = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'application_of_surrender',
        },
      };
      ws.value.send(JSON.stringify(msg_json));
    }
  };

  /**
   * 认输确认
   */
  const handleAdmitDefeat = (type: number) => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) {
      const msg_json = {
        path: 'gobang',
        params: {
          action: 'admit_defeat',
          admit_defeat_confirm: type,
        },
      };
      ws.value.send(JSON.stringify(msg_json));
      surrenderRequest.value = false;
    }
  };

  /**
   * 重新开始
   */
  const handleRestart = () => {
    board.value = Array(15)
      .fill(0)
      .map(() => Array(15).fill(0));
    turn.value = 'black';
    gameStatus.value = 'waiting';
    currentPlayer.ready = false;
    surrenderRequest.value = false;
    winnerInfo.value.show = false;
    winnerInfo.value.winner = '';
    winnerInfo.value.reason = '';
    lastRow.value = null;
    lastCol.value = null;
  };

  return {
    currentRoom,
    currentPlayer,
    rooms,
    board,
    turn,
    gameStatus,
    surrenderRequest,
    winnerInfo,
    lastRow,
    lastCol,
    handleRoomList,
    handleCreateRoom,
    handleJoinRoom,
    handleReady,
    handleLeaveRoom,
    handleCellClick,
    handleSurrenderRequest,
    handleRestart,
    handleAdmitDefeat,
    setWS,
    setCurrentPlayer,
    setRooms,
    setRoomsPlayerCount,
    setCurrentRoom,
    setRoomsExitRoom,
    setCurrentPlayerReady,
    setGameStart,
    setBoard,
    setWinnerInfo,
    setSurrenderRequest,
  };
});
