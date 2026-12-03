<script lang="ts" setup>
  import { ref, onMounted, onUnmounted } from 'vue';
  import { useGobangStore } from '@/store/modules/gobang';
  import { useWebSocketStore } from '@/store/modules/websocket';

  const gobang = useGobangStore();
  const wsStore = useWebSocketStore();

  const timer = ref();

  const linkWS = () => {
    timer.value = setInterval(() => {
      if (wsStore.ws && wsStore.ws.readyState === WebSocket.OPEN) {
        gobang.setWS(wsStore.ws);
        window['$message'].success('服务器连接成功');
        gobang.setCurrentPlayer();
        gobang.handleRoomList();

        clearInterval(timer.value);
      }
    }, 1000);
  };

  onMounted(() => {
    linkWS();
  });

  onUnmounted(() => {
    if (timer.value) clearInterval(timer.value);
  });
</script>

<template>
  <div>
    <div class="flex flex-col gap-6">
      <!-- 标题 -->
      <h1
        class="text-10xl font-bold text-center bg-gradient-to-r from-blue-400 to-purple-400 bg-clip-text text-transparent"
      >
        五子棋 · 对战房间
      </h1>

      <!-- 主面板: 未加入房间时显示房间列表 -->
      <div
        v-if="!gobang.currentRoom"
        class="bg-gray-800 rounded-2xl p-6 shadow-xl border border-gray-700"
      >
        <div class="flex justify-between items-center mb-4">
          <h2 class="text-[4rem] font-semibold flex items-center gap-2 text-white">对战房间</h2>
          <button
            @click="gobang.handleCreateRoom"
            class="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 text-[5rem] cursor-pointer rounded-lg flex items-center gap-2 transition"
          >
            <i class="fas fa-plus-circle"></i> 创建房间
          </button>
          <button
            @click="gobang.handleRoomList"
            class="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 text-[5rem] cursor-pointer rounded-lg flex items-center gap-2 transition"
          >
            刷新
          </button>
        </div>
        <div v-if="gobang.rooms.length > 0" class="grid gap-3">
          <div
            v-for="room in gobang.rooms"
            :key="room.id"
            class="flex items-center justify-between bg-gray-700/50 rounded-xl p-3 border border-gray-600 hover:border-blue-500 transition"
          >
            <div class="flex items-center gap-3">
              <i class="fas fa-chess-board text-[8rem] text-amber-400"></i>
              <div>
                <div class="text-[6rem] font-medium c-green">{{ room.name }}</div>
                <div class="text-[4rem] text-gray-400">
                  {{ room.playerCount }}/{{ room.maxPlayers }} 人 ·
                  <span
                    :class="
                      room.status === 'waiting'
                        ? 'text-green-400'
                        : room.status === 'playing'
                        ? 'text-yellow-400'
                        : 'text-gray-400'
                    "
                  >
                    {{
                      room.status === 'waiting'
                        ? '等待中'
                        : room.status === 'playing'
                        ? '游戏中'
                        : '已结束'
                    }}
                  </span>
                </div>
              </div>
            </div>
            <button
              @click="gobang.handleJoinRoom(room.id)"
              class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-1.5 rounded-lg text-[5rem] cursor-pointer transition"
              :disabled="room.playerCount >= room.maxPlayers"
            >
              加入
            </button>
          </div>
        </div>
        <div v-if="gobang.rooms.length === 0" class="text-white align-center text-[4rem]">
          暂无房间
        </div>
      </div>

      <!-- 房间内界面 -->
      <div
        v-else
        class="bg-gray-800 rounded-2xl p-6 shadow-xl border border-gray-700 flex flex-col gap-6"
      >
        <!-- 房间头部信息 -->
        <div
          class="flex flex-col md:flex-row items-center justify-between gap-4 border-b border-gray-700 pb-4"
        >
          <div class="flex items-center gap-3">
            <i class="fas fa-chess-queen text-3xl text-amber-400"></i>
            <div>
              <h2 class="text-[8rem] c-[wheat] font-bold">{{ gobang.currentRoom.room_name }}</h2>
              <p class="text-[4rem] text-gray-400">
                房间ID: {{ gobang.currentRoom.room_number }} · 玩家:
                {{ gobang.currentPlayer.name }} ({{
                  gobang.currentPlayer.color === 'black' ? '黑棋' : '白棋'
                }})
              </p>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <!-- 准备按钮 -->
            <button
              v-if="gobang.gameStatus === 'waiting' && !gobang.currentPlayer.ready"
              @click="gobang.handleReady"
              class="bg-emerald-600 hover:bg-emerald-500 text-white px-5 py-2 rounded-lg flex items-center gap-2 transition"
            >
              <i class="fas fa-check-circle"></i> 准备开始
            </button>
            <span
              v-else-if="gobang.gameStatus === 'waiting' && gobang.currentPlayer.ready"
              class="text-emerald-400 bg-emerald-900/50 px-4 py-2 rounded-lg flex items-center gap-2"
            >
              <i class="fas fa-hourglass-half"></i> 等待对手准备...
            </span>
            <!-- 认输按钮 (对局中) -->
            <button
              v-if="gobang.gameStatus === 'playing'"
              @click="gobang.handleSurrenderRequest"
              class="bg-rose-600 hover:bg-rose-500 text-white px-5 py-2 rounded-lg flex items-center gap-2 transition"
            >
              <i class="fas fa-flag"></i> 认输申请
            </button>
            <!-- 退出房间 -->
            <button
              @click="gobang.handleLeaveRoom"
              class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg flex items-center gap-2 transition"
            >
              <i class="fas fa-sign-out-alt"></i> 退出房间
            </button>
          </div>
        </div>

        <!-- 游戏状态栏 -->
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center gap-4">
            <span class="flex items-center gap-2">
              <span
                class="w-16 h-16 rounded-full bg-gray-900 border border-gray-500 inline-block"
              ></span>
              <span class="text-[4rem] c-[wheat]">黑棋</span>
              <span
                v-if="gobang.turn === 'black'"
                class="text-[4rem] bg-green-600 px-2 py-0.5 rounded-full animate-pulse"
                >当前回合</span
              >
            </span>
            <span class="flex items-center gap-2">
              <span
                class="w-16 h-16 rounded-full bg-white border border-gray-300 inline-block"
              ></span>
              <span class="text-[4rem] c-[wheat]">白棋</span>
              <span
                v-if="gobang.turn === 'white'"
                class="text-[4rem] bg-green-600 px-2 py-0.5 rounded-full animate-pulse"
                >当前回合</span
              >
            </span>
          </div>
          <div class="text-[4rem] text-gray-400">
            状态:
            {{
              gobang.gameStatus === 'waiting'
                ? '等待准备'
                : gobang.gameStatus === 'playing'
                ? '对局中'
                : '已结束'
            }}
          </div>
        </div>

        <!-- 棋盘 15x15 -->
        <div class="flex justify-center">
          <div class="overflow-x-auto w-full md:w-[unset]">
            <div
              class="grid grid-cols-15 gap-0 bg-black-800/60 p-8 rounded-lg shadow-8xl border-4 border-black-900 w-fit min-w-max"
              style="grid-template-columns: repeat(15, minmax(0, 1fr)); width: fit-content"
            >
              <div v-for="(row, rowIndex) in gobang.board" :key="rowIndex" class="contents">
                <div
                  v-for="(cell, colIndex) in row"
                  :key="colIndex"
                  class="w-32 h-32 sm:w-40 sm:h-40 md:w-48 md:h-48 relative flex items-center justify-center cursor-pointer transition-all bg-[antiquewhite] duration-75 border border-[black]"
                  :class="{
                    // 你可以选择的棋子
                    'bg-[antiquewhite] hover:bg-[dimgrey] active:bg-[dimgrey]':
                      cell === 0 &&
                      gobang.gameStatus === 'playing' &&
                      gobang.turn === gobang.currentPlayer.color,
                    // 没轮到你的其余棋子
                    'bg-[antiquewhite]':
                      cell === 0 &&
                      !(
                        gobang.gameStatus === 'playing' &&
                        gobang.turn === gobang.currentPlayer.color
                      ),
                    // 已选择的棋子
                    'bg-[antiquewhite]': cell !== 0,
                    // 最后一步
                    'bg-[slateblue]':
                      cell !== 0 && rowIndex === gobang.lastRow && colIndex === gobang.lastCol,
                  }"
                  @click="gobang.handleCellClick(rowIndex, colIndex)"
                >
                  <!-- 棋子 -->
                  <div
                    v-if="cell === 1"
                    class="w-6 h-6 sm:w-8 sm:h-8 md:w-10 md:h-10 rounded-full bg-gray-900 border border-gray-600 shadow-lg transform transition hover:scale-105"
                  ></div>
                  <div
                    v-else-if="cell === 2"
                    class="w-6 h-6 sm:w-8 sm:h-8 md:w-10 md:h-10 rounded-full bg-white border border-gray-400 shadow-lg transform transition hover:scale-105"
                  ></div>
                  <!-- 网格交叉点辅助 -->
                  <div v-else class="w-1 h-1 rounded-full bg-amber-900/50"></div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- 认输申请弹窗 (当收到认输请求时显示) -->
        <div
          v-if="gobang.surrenderRequest"
          class="fixed inset-0 bg-black/70 flex items-center justify-center z-50"
        >
          <div
            class="bg-gray-800 rounded-2xl p-[8rem] max-w-[96rem] w-full mx-4 border border-gray-600 shadow-2xl"
          >
            <h3 class="text-[4rem] font-bold mb-4 flex items-center gap-2 c-[red]"
              ><i class="fas fa-flag text-rose-400"></i> 认输申请</h3
            >
            <p class="text-gray-300 mb-6">对方申请认输，你是否同意？</p>
            <div class="flex justify-end gap-3">
              <button
                @click="gobang.handleAdmitDefeat(0)"
                class="px-5 py-2 bg-gray-600 hover:bg-gray-500 rounded-lg transition"
                >拒绝</button
              >
              <button
                @click="gobang.handleAdmitDefeat(1)"
                class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 rounded-lg transition"
                >同意认输</button
              >
            </div>
          </div>
        </div>

        <!-- 胜利结算弹窗 -->
        <div
          v-if="gobang.winnerInfo.show"
          class="fixed inset-0 bg-black/70 flex items-center justify-center z-50"
        >
          <div
            class="bg-gray-800 rounded-2xl p-[8rem] max-w-[96rem] w-full mx-4 border border-gray-600 shadow-2xl text-center"
          >
            <div class="text-24xl mb-4">
              <i
                v-if="gobang.winnerInfo.winner === 'black'"
                class="fas fa-crown text-amber-400"
              ></i>
              <i v-else class="fas fa-crown text-gray-200"></i>
            </div>
            <h3 class="text-[8rem] font-bold mb-2 c-[red]">
              {{ gobang.winnerInfo.winner === 'black' ? '黑棋' : '白棋' }} 胜利！
            </h3>
            <p class="text-gray-400 mb-6">
              {{ gobang.winnerInfo.reason === 'five' ? '五子连珠' : '对方认输' }}
            </p>
            <button
              @click="gobang.handleRestart"
              class="bg-blue-600 hover:bg-blue-500 px-8 py-2 rounded-lg transition"
            >
              再来一局
            </button>
          </div>
        </div>
      </div>

      <!-- 调试信息 / 状态提示 -->
      <div class="text-[4rem] text-gray-500 text-center mt-2 mb-[5rem]">
        点击格子落子 · 当前玩家: {{ gobang.currentPlayer.name }} ({{
          gobang.currentPlayer.color || '未分配'
        }})
      </div>
    </div>
  </div>
</template>
