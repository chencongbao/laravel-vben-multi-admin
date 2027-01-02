<script setup lang="ts">
import Security from './Security.vue';
import { api, signedOut, username } from './session';
</script>
<template>
    <Security
        tab="security"
        :username="username"
        :api="api"
        :all-devices="false"
        @signed-out="signedOut"
    />
</template>
