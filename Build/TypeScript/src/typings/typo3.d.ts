// TYPO3's backend serves its modules through the browser importmap, so no npm package provides their types.
// Only the surface of the notification module that the extension calls.

declare module '@typo3/backend/notification.js' {
  const Notification: {
    error(title: string, message?: string, duration?: number): void;
  };
  export default Notification;
}
