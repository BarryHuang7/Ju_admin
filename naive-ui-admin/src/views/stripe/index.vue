<template>
  <n-button type="info" @click="pay()" class="mt-20 md:mt-10 mr-10">支付</n-button>
</template>

<script lang="ts" setup>
	const pay = () => {
		console.log('ok');
	};
</script>
