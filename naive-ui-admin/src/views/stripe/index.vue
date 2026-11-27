<script lang="ts" setup>
  import { ref, onMounted, onUnmounted } from 'vue';
  import { createCheckoutSession } from '@/api/hyperf/hyperf';
  import { useUserStore } from '@/store/modules/user';

  const userStore = useUserStore();
  const token = userStore.getToken;
  const loading = ref(false);
  const points = ref(0);
  const ws = ref<WebSocket>();
  const timer = ref();

  /**
   * 支付
   */
  const pay = () => {
    loading.value = true;

    createCheckoutSession()
      .then((res: any) => {
        if (res.code === 200 && res.data?.url) {
          window.open(res.data.url, '_blank');
        }
      })
      .finally(() => {
        loading.value = false;
      });
  };

  /**
   * 连接websocket
   */
  const linkWS = () => {
    ws.value = new WebSocket(`ws://120.77.94.68/websocket?token=${token}`);

    if (ws.value) {
      timer.value = setInterval(() => {
        ping();
      }, 20000);

      ws.value.onopen = () => {
        getUserInfo();
      };

      ws.value.onmessage = (msg) => {
        const result = JSON.parse(msg.data);

        if (result?.code === 200) {
          const type = result?.type || 0;
          const data = result?.data || [];
          const message = result?.msg || '';

          if (type === 1) {
            window['$message'].success(`订单【${data.order_no}】 ${message}` || '支付成功');

            points.value =
              Math.round((Number(points.value) + Number(data.change_points)) * 100) / 100;
            userStore.setUserPoints(points.value);
          } else if (type === 3) {
            points.value = data.points;
            userStore.setUserPoints(points.value);
          }
        }
      };
    }
  };

  /**
   * 发送ping
   */
  const ping = () => {
    if (ws.value && ws.value.readyState === WebSocket.OPEN) ws.value.send('ping');
  };

  /**
   * 获取用户信息
   */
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

  onMounted(() => {
    linkWS();
  });

  onUnmounted(() => {
    if (timer.value) clearInterval(timer.value);
  });
</script>

<template>
  <div>
    <div class="mt-20 flex items-center">
      <div>
        <span class="c-green">卡号：4242 4242 4242 4242</span>
        <span class="ml-6">其他信息乱填</span>
      </div>
      <n-button type="info" @click="pay()" class="ml-10" :loading="loading">支付</n-button>
    </div>

    <div>当前积分：{{ points }}</div>
  </div>
</template>
