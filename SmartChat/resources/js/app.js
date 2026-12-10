import './echo';

// The chat screen is the only page that needs the big chat bundle.
if (document.getElementById('chat-app')) {
    import('./chat/app.js').then(({ boot }) => boot());
}
