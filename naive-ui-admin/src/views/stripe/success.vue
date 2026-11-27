<script lang="ts" setup>
  import { ref, onMounted, onUnmounted } from 'vue';
  import { useRouter, useRoute } from 'vue-router';
  import { useTabsViewStore } from '@/store/modules/tabsView';

  const router = useRouter();
  const route = useRoute();
  const tabsViewStore = useTabsViewStore();
  const timer = ref();
  const timer2 = ref();
  const time = ref(3);

  onMounted(() => {
    timer2.value = setInterval(() => {
      if (time.value > 0) time.value--;
    }, 1000);

    timer.value = setTimeout(() => {
      if (tabsViewStore.tabsList.length > 1) {
        tabsViewStore.closeCurrentTab(route);
      }
      router.push('/stripe/index');
    }, 3000);
  });

  onUnmounted(() => {
    if (timer.value) clearTimeout(timer.value);
    if (timer2.value) clearInterval(timer2.value);
  });
</script>

<template>
  <div class="flex items-center justify-center c-green text-[10rem]">
    支付成功，{{ time }}秒后跳转
  </div>
</template>
