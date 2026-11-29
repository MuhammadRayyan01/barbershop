'use strict';

document.addEventListener('DOMContentLoaded', ()=>{
    const loginForm = document.getElementById('login-form');
    const loginInput = document.getElementById('login-identifier');
    const passwordInput = document.getElementById('login-password');
    const submitButton = document.getElementById('login-submit');
    const errorMessage = document.getElementById('login-message');

    if(!loginForm){
        console.error('Login form not found');
        return;
    }

    loginForm.addEventListener('submit', async (event)=> {
        event.preventDefault();

        const login = loginInput.value.trim();
        const password = passwordInput.value;

        errorMessage.textContent = '';
        errorMessage.classList.add('hidden');

        if(!login || !password){
            showMessage('Username/email and password are required.');
            return;
        }

        submitButton.disabled=true; 
        submitButton.innerHTML = 'Signing in...';
        submitButton.classList.add('opacity-70', 'cursor-not-allowed');

        try{
            const response = await fetch('../backend/auth/login.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                credentials: 'same-origin',
                body: JSON.stringify({
                    login: login,
                    password: password
                })
            });

            const result = await response.json();

            if(!response.ok || !result.success){
                throw new Error(result.message || 'Sign in failed. Please try again.');
            }

            console.log('login successful: ', result.data);

            const next = new URLSearchParams(window.location.search).get('next');
            window.location.href = next === 'booking'
                ? 'booking/booking.php'
                : 'dashboard/index.php';
        }catch(error){
            console.error('login error: ', error);
            showMessage(error.message || 'Unable to connect to the server.');
        }finally{
            submitButton.disabled = false;
            submitButton.innerHTML = 'Sign In <span class="material-symbols-outlined text-[18px]">arrow_forward</span>';

            submitButton.classList.remove('opacity-70', 'cursor-not-allowed');
        }

    });

    function showMessage(message){
        errorMessage.textContent = message;
        errorMessage.classList.remove('hidden');
    }
});