import { ref } from 'vue';

// One "find a bird" search for the whole app: the top bar, the Home search box and Ctrl/Cmd+K all open it
const open = ref(false);

export function usePigeonFinder() {
    return {
        open,
        openFinder: () => {
            open.value = true;
        },
    };
}
