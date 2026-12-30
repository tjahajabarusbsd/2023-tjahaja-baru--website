// Config publik Firebase Web untuk Web Push PWA (aman ada di repo, bukan secret).
// Nilai bisa dioverride lewat env saat build (VITE_FIREBASE_*).
export const firebaseConfig = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY || 'AIzaSyAo2TQTFHnJfyyDVGgra5Is5q_iEw98hUA',
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN || 'tb-app-project.firebaseapp.com',
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID || 'tb-app-project',
  storageBucket: import.meta.env.VITE_FIREBASE_STORAGE_BUCKET || 'tb-app-project.firebasestorage.app',
  messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID || '197315903785',
  appId: import.meta.env.VITE_FIREBASE_APP_ID || '1:197315903785:web:d67ba68fcad13765607738',
  measurementId: import.meta.env.VITE_FIREBASE_MEASUREMENT_ID || 'G-T4RH6P6LM5',
}

// VAPID public key dari Firebase Console -> Cloud Messaging -> Web Push certificates.
export const vapidKey = import.meta.env.VITE_FIREBASE_VAPID_KEY
  || 'BLHJs0nNULf6kup6PuUIw6t6sinZICejdRw-div0aCb3f5Xy-Vwr8T2Whp-xMGyQNmdNoGHSqbqLLpr-6E4WORE'
