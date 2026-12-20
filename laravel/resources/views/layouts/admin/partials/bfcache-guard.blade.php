<script>
window.addEventListener('pageshow', function (event) {
	var entry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
	var backForward = entry && entry.type === 'back_forward';
	if (event.persisted || backForward) {
		window.location.reload();
	}
});
</script>
