/*
 * Trình soạn mẫu hợp đồng — ngăn xếp Hoàn tác/Làm lại (logic thuần, không đụng DOM).
 * Dùng chung trình duyệt (window.ContractEditorHistory) và Node (kiểm thử: node --test tests/js).
 * Trạng thái: { limit, stack: string[], index } — mọi hàm trả về trạng thái MỚI, không sửa trạng thái cũ.
 * limit = STEPS + 1 ảnh chụp, tức tối đa STEPS (100) bước hoàn tác.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ContractEditorHistory = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var STEPS = 100;

    function create(steps) {
        var n = typeof steps === 'number' && steps > 0 ? Math.floor(steps) : STEPS;
        return { limit: n + 1, stack: [], index: -1 };
    }

    function current(state) {
        return state.index >= 0 ? state.stack[state.index] : null;
    }

    function push(state, snapshot) {
        if (typeof snapshot !== 'string' || current(state) === snapshot) {
            return state;
        }
        var stack = state.stack.slice(0, state.index + 1);
        stack.push(snapshot);
        while (stack.length > state.limit) {
            stack.shift();
        }
        return { limit: state.limit, stack: stack, index: stack.length - 1 };
    }

    function canUndo(state) {
        return state.index > 0;
    }

    function canRedo(state) {
        return state.index >= 0 && state.index < state.stack.length - 1;
    }

    function undo(state) {
        return canUndo(state) ? { limit: state.limit, stack: state.stack, index: state.index - 1 } : state;
    }

    function redo(state) {
        return canRedo(state) ? { limit: state.limit, stack: state.stack, index: state.index + 1 } : state;
    }

    function reset(state, snapshot) {
        return push({ limit: state.limit, stack: [], index: -1 }, snapshot);
    }

    return {
        STEPS: STEPS,
        create: create,
        current: current,
        push: push,
        canUndo: canUndo,
        canRedo: canRedo,
        undo: undo,
        redo: redo,
        reset: reset,
    };
});
