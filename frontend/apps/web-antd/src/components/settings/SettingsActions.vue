<template>
    <div class="settings-actions">
        <div class="buttons"><slot></slot></div>
    </div>
</template>
<style scoped>
.settings-actions {
    min-width: 0;
    padding-top: 6px;
    container-type: inline-size;
}

.buttons {
    display: flex;
    gap: 10px;
}

.buttons :deep(button) {
    flex: 1 1 0;
    min-width: 0;
    height: 38px;
}

@container (min-width: 760px) {
    .buttons {
        padding-inline-start: 176px;
    }

    .buttons :deep(button) {
        flex: none;
        min-width: 100px;
    }
}
</style>
