<script lang="ts" setup>
  import { ref, onMounted } from 'vue';
  import { createCheckoutSession } from '@/api/hyperf/hyperf';
  import { useUserStore } from '@/store/modules/user';
  import { useWebSocketStore } from '@/store/modules/websocket';

  const userStore = useUserStore();
  const wsStore = useWebSocketStore();
  const loading = ref(false);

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

  onMounted(() => {
    wsStore.getUserInfo();
  });
</script>

<template>
  <div>
    <div class="mt-20">
      <n-space vertical :size="12">
        <n-alert title="功能说明" type="info">
          <span>这是使用</span>
          <span class="high-light">Hyperf 3.2</span>
          <span>框架调用</span>
          <span class="high-light">Stripe</span>
          <span>的SDK。点击</span>
          <span class="high-light">支付</span>
          <span>按钮会通过</span>
          <span class="high-light">RabbitMQ</span>
          <span>调用队列创建支付订单，然后会使用</span>
          <span class="high-light">WebHook</span>
          <span>监听事件，乐观锁原子更新订单信息和用户积分余额，然后通过</span>
          <span class="high-light">WebSocket</span>
          <span>通知前端。</span>
        </n-alert>
      </n-space>
    </div>

    <div class="mt-20 flex items-center">
      <div>
        <span class="c-green">卡号：4242 4242 4242 4242</span>
        <span class="ml-6">其他信息乱填</span>
      </div>
      <n-button type="info" @click="pay()" class="ml-10" :loading="loading">支付</n-button>
    </div>

    <div>当前积分：{{ userStore.info.points }}</div>
  </div>
</template>

<style>
  .high-light {
    padding: 0 6px;
    margin: 0 2px;
    border-radius: 3px;
    display: inline-block;
    color: #000;
    background: rgb(99, 226, 183);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  }
</style>
